<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Notice\CreateNotice;
use App\Actions\Notice\DeleteNotice;
use App\Actions\Notice\PublishNotice;
use App\Actions\Notice\SendNoticePush;
use App\Actions\Notice\UnpublishNotice;
use App\Actions\Notice\UpdateNotice;
use App\Enums\NoticeKind;
use App\Enums\NoticePushTarget;
use App\Enums\ShipperProfile;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveNoticeRequest;
use App\Http\Requests\Admin\SendNoticePushRequest;
use App\Models\ActivityLog;
use App\Models\Notice;
use App\Models\Organization;
use App\Support\Admin\NoticeEvent;
use App\Support\Admin\NoticeState;
use App\Support\Notice\NoticeRecipients;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Avis et informations de l'espace invité (rôle editor) : création non publiée, modification, publication, retrait de
 * la publication, retrait de l'avis et envoi unique en notification push (App\Actions\Notice). Aucun avis n'est écrit
 * à la place de l'OIC.
 */
class NoticeController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $filter = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : '';
        $state = NoticeState::tryFrom($filter('statut'));
        $kind = NoticeKind::tryFrom($filter('type'));
        $term = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filter('q'));

        $notices = Notice::query()
            ->when($state, fn (Builder $query) => $state->filter($query))
            ->when($kind, fn (Builder $query) => $query->where('kind', $kind))
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereRaw("title_fr like ? escape '!'", ["%{$term}%"])
                ->orWhereRaw("title_en like ? escape '!'", ["%{$term}%"])))
            ->latestFirst()
            ->paginate(self::PER_PAGE);

        return view('admin.notices.index', [
            'notices' => $notices,
            'state' => $state,
            'counts' => NoticeState::counts(),
            'kind' => $kind,
            'kinds' => NoticeKind::options(),
            'filtered' => $state !== null || $kind !== null || $term !== '',
        ]);
    }

    public function create(): View
    {
        return view('admin.notices.form', ['notice' => null, 'kinds' => NoticeKind::options()]);
    }

    public function store(SaveNoticeRequest $request, CreateNotice $action): RedirectResponse
    {
        $notice = $action->handle($request->user(), $request->notice());

        return redirect()->route('admin.notices.show', $notice)
            ->with('success', 'Avis créé, non publié : publiez-le pour l’afficher sur le portail et dans l’application.');
    }

    public function show(Notice $notice): View
    {
        $notice->load('pushTargetOrganization');
        $pushable = $notice->is_published && ! $notice->isExpired() && $notice->push_sent_at === null;

        return view('admin.notices.show', [
            'notice' => $notice,
            'state' => NoticeState::of($notice),
            'pushable' => $pushable,
            'targets' => NoticePushTarget::options(),
            'profiles' => ShipperProfile::options(),
            'recipients' => $pushable ? $this->recipientCounts() : [],
            'organizations' => $pushable
                ? Organization::query()->orderBy('legal_name')->orderBy('id')->get(['uuid', 'legal_name', 'profile'])
                : collect(),
            'events' => ActivityLog::query()->with('user')->whereMorphedTo('subject', $notice)
                ->whereIn('action', NoticeEvent::cases())->latest('id')->limit(50)->get(),
        ]);
    }

    public function edit(Notice $notice): View
    {
        return view('admin.notices.form', ['notice' => $notice, 'kinds' => NoticeKind::options()]);
    }

    public function update(SaveNoticeRequest $request, Notice $notice, UpdateNotice $action): RedirectResponse
    {
        $changed = $action->handle($notice, $request->user(), $request->notice());

        return redirect()->route('admin.notices.show', $notice)
            ->with($changed ? 'success' : 'info', $changed ? 'Avis enregistré.' : 'Aucune modification.');
    }

    /** Refus `notice.expired` : la fin de validité est passée. */
    public function publish(Request $request, Notice $notice, PublishNotice $action): RedirectResponse
    {
        try {
            $changed = $action->handle($notice, $request->user());
        } catch (ActionRefused $e) {
            return redirect()->route('admin.notices.show', $notice)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.notices.show', $notice)->with($changed ? 'success' : 'info', $changed
            ? ($notice->starts_at?->isFuture() ? 'Avis publié : il paraîtra au début de sa validité.' : 'Avis publié sur le portail et dans l’application.')
            : 'Aucune modification.');
    }

    public function unpublish(Request $request, Notice $notice, UnpublishNotice $action): RedirectResponse
    {
        $changed = $action->handle($notice, $request->user());

        return redirect()->route('admin.notices.show', $notice)
            ->with($changed ? 'success' : 'info', $changed ? 'Avis retiré de la publication.' : 'Aucune modification.');
    }

    public function destroy(Request $request, Notice $notice, DeleteNotice $action): RedirectResponse
    {
        $action->handle($notice, $request->user());

        return redirect()->route('admin.notices.index')->with('success', 'Avis « '.$notice->title_fr.' » supprimé.');
    }

    /** Refus : notice.push_unpublished, push_expired, push_already_sent, push_no_recipients. */
    public function sendPush(SendNoticePushRequest $request, Notice $notice, SendNoticePush $action): RedirectResponse
    {
        try {
            $count = $action->handle($notice, $request->user(), $request->validated());
        } catch (ActionRefused $e) {
            return redirect()->route('admin.notices.show', $notice)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.notices.show', $notice)->with('success', sprintf(
            'Avis envoyé en notification push à %s %s.',
            number_format($count, 0, ',', "\u{202F}"),
            $count > 1 ? 'chargeurs' : 'chargeur',
        ));
    }

    /** @return array<string, int> `all` ou valeur de profil => destinataires (NoticeRecipients) */
    private function recipientCounts(): array
    {
        $counts = ['all' => NoticeRecipients::query(NoticePushTarget::All)->count()];

        foreach (ShipperProfile::cases() as $profile) {
            $counts[$profile->value] = NoticeRecipients::query(NoticePushTarget::Profile, $profile)->count();
        }

        return $counts;
    }
}

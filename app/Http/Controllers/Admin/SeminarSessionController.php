<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Seminar\CancelSeminarSession;
use App\Actions\Seminar\CreateSeminarSession;
use App\Actions\Seminar\DeleteSeminarSession;
use App\Actions\Seminar\ExportSeminarRegistrations;
use App\Actions\Seminar\PublishSeminarSession;
use App\Actions\Seminar\RecordSeminarAttendance;
use App\Actions\Seminar\UnpublishSeminarSession;
use App\Actions\Seminar\UpdateSeminarSession;
use App\Enums\SeminarKind;
use App\Enums\SeminarRegistrationStatus;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RecordSeminarAttendanceRequest;
use App\Http\Requests\Admin\SaveSeminarSessionRequest;
use App\Http\Requests\Admin\SeminarReasonRequest;
use App\Models\ActivityLog;
use App\Models\SeminarSession;
use App\Support\Admin\QueueCounts;
use App\Support\Admin\RecordAction;
use App\Support\Admin\SeminarEvent;
use App\Support\Admin\SeminarQueue;
use App\Support\Admin\SeminarSessionState;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Séminaires de formation (rôle training_officer) : sessions (création non publiée, modification, publication, retrait,
 * annulation), inscriptions, présence et export CSV. Chaque décision appelle l'action métier (App\Actions\Seminar) ;
 * un refus du domaine revient sur la page avec son message. Aucune session n'est écrite à la place de l'OIC.
 */
class SeminarSessionController extends Controller
{
    private const PER_PAGE = 25;

    private const REGISTRATIONS_PER_PAGE = 50;

    public function index(Request $request): View
    {
        $counts = SeminarQueue::counts();
        $tab = SeminarQueue::tryFrom((string) $request->query('statut')) ?? SeminarQueue::Upcoming;
        $term = is_string($value = $request->query('q')) ? str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($value)) : '';

        $sessions = SeminarSession::query()
            ->withCount(['activeRegistrations', 'registrations as pending_registrations_count' => fn (Builder $query) => $query->where('status', SeminarRegistrationStatus::Pending)])
            ->tap(fn (Builder $query) => $tab->filter($query))
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereRaw("title_fr like ? escape '!'", ["%{$term}%"])
                ->orWhereRaw("city like ? escape '!'", ["%{$term}%"])))
            ->orderBy('starts_at', $tab->direction())->orderBy('id', $tab->direction())
            ->paginate(self::PER_PAGE)->withQueryString();

        return view('admin.seminars.index', ['sessions' => $sessions, 'tab' => $tab, 'counts' => $counts]);
    }

    public function create(): View
    {
        return view('admin.seminars.form', ['session' => null, 'kinds' => SeminarKind::options()]);
    }

    public function store(SaveSeminarSessionRequest $request, CreateSeminarSession $action): RedirectResponse
    {
        $session = $action->handle($request->user(), $request->sessionData());

        return redirect()->route('admin.seminars.show', $session)
            ->with('success', 'Session créée, non publiée : publiez-la pour l’ouvrir aux inscriptions.');
    }

    public function show(Request $request, SeminarSession $session): View
    {
        $status = SeminarRegistrationStatus::tryFrom((string) $request->query('statut'));
        $counts = $session->registrations()->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)->all();

        $registrations = $session->registrations()
            ->with(['organization:id,uuid,legal_name', 'payments:id,payable_type,payable_id,status'])
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->orderBy('id')
            ->paginate(self::REGISTRATIONS_PER_PAGE)->withQueryString();

        return view('admin.seminars.show', [
            'session' => $session,
            'state' => SeminarSessionState::of($session),
            'status' => $status,
            'counts' => $counts,
            'taken' => $session->activeRegistrations()->count(),
            'registrations' => $registrations,
            // Brouillon créé par erreur : jamais publié, non annulé, sans aucune inscription (DeleteSeminarSession contrôle).
            'deletable' => ! $session->is_published && ! $session->isCancelled() && array_sum($counts) === 0 && $request->user()->can('delete', $session),
            'canRecordAttendance' => $session->hasStarted() && ! $session->isCancelled() && $request->user()->can('recordAttendance', $session),
            'actions' => $this->actions($session, (int) (($counts[SeminarRegistrationStatus::Pending->value] ?? 0) + ($counts[SeminarRegistrationStatus::Confirmed->value] ?? 0))),
            'events' => ActivityLog::query()->with('user')->whereMorphedTo('subject', $session)
                ->whereIn('action', SeminarEvent::cases())->latest('id')->limit(50)->get(),
        ]);
    }

    public function edit(SeminarSession $session): View|RedirectResponse
    {
        if ($session->isCancelled()) {
            return redirect()->route('admin.seminars.show', $session)->with('error', __('domain.seminar_session_cancelled'));
        }

        return view('admin.seminars.form', ['session' => $session, 'kinds' => SeminarKind::options()]);
    }

    public function update(SaveSeminarSessionRequest $request, SeminarSession $session, UpdateSeminarSession $action): RedirectResponse
    {
        try {
            $changed = $action->handle($session, $request->user(), $request->sessionData());
        } catch (PortailException $e) {
            return redirect()->route('admin.seminars.show', $session)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.seminars.show', $session)
            ->with($changed ? 'success' : 'info', $changed ? 'Session enregistrée.' : 'Aucune modification.');
    }

    public function publish(Request $request, SeminarSession $session, PublishSeminarSession $action): RedirectResponse
    {
        return $this->run($session, fn () => $action->handle($session, $request->user())
            ? 'Session publiée : elle paraît au calendrier et ses inscriptions sont ouvertes.'
            : 'Aucune modification : la session était déjà publiée.');
    }

    public function unpublish(Request $request, SeminarSession $session, UnpublishSeminarSession $action): RedirectResponse
    {
        return $this->run($session, fn () => $action->handle($session, $request->user())
            ? 'Session retirée du calendrier : les inscriptions sont fermées ; celles déjà faites restent.'
            : 'Aucune modification : la session n’était pas publiée.');
    }

    public function cancel(SeminarReasonRequest $request, SeminarSession $session, CancelSeminarSession $action): RedirectResponse
    {
        return $this->run($session, function () use ($action, $session, $request) {
            $count = $action->handle($session, $request->user(), $request->reason());

            return 'Session annulée. '.match ($count) {
                0 => 'Aucune inscription n’était en cours.',
                1 => '1 inscription annulée ; son inscrit est prévenu, avec le motif.',
                default => $count.' inscriptions annulées ; leurs inscrits sont prévenus, avec le motif.',
            };
        });
    }

    public function recordAttendance(RecordSeminarAttendanceRequest $request, SeminarSession $session, RecordSeminarAttendance $action): RedirectResponse
    {
        return $this->run($session, function () use ($action, $session, $request) {
            $count = $action->handle($session, $request->user(), $request->registrations());

            return match ($count) {
                0 => 'Aucun changement : ces participants étaient déjà marqués présents.',
                1 => '1 participant marqué présent. Son attestation est en préparation.',
                default => $count.' participants marqués présents. Leurs attestations sont en préparation.',
            };
        }, back: true);
    }

    /** Refus `seminar.session_published`, `seminar.session_cancelled` et `seminar.session_has_registrations` : retour à la fiche. */
    public function destroy(Request $request, SeminarSession $session, DeleteSeminarSession $action): RedirectResponse
    {
        try {
            $action->handle($session, $request->user());
        } catch (PortailException $e) {
            return redirect()->route('admin.seminars.show', $session)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.seminars.index')->with('success', 'Brouillon « '.$session->title_fr.' » supprimé.');
    }

    /** CSV en flux, écrit par l'action (journal sans contenu). */
    public function export(Request $request, SeminarSession $session, ExportSeminarRegistrations $action): StreamedResponse
    {
        return $action->handle($session, $request->user());
    }

    /**
     * Un refus du domaine ramène à la fiche (ou à la page d'origine, pour garder la pagination), avec son message.
     *
     * @param  callable(): string  $action  renvoie le message de réussite
     */
    private function run(SeminarSession $session, callable $action, bool $back = false): RedirectResponse
    {
        $response = $back ? redirect()->back(fallback: route('admin.seminars.show', $session)) : redirect()->route('admin.seminars.show', $session);

        try {
            $message = $action();
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        }

        Cache::forget(QueueCounts::CACHE_KEY);

        return $response->with('success', $message);
    }

    /** @return list<RecordAction> */
    private function actions(SeminarSession $session, int $open): array
    {
        if ($session->isCancelled()) {
            return [];
        }

        $warning = match ($open) {
            0 => null,
            1 => 'L’inscription en cours (en attente ou confirmée) sera annulée et son inscrit prévenu, avec le motif.',
            default => 'Les '.$open.' inscriptions en cours (en attente ou confirmées) seront annulées et leurs inscrits prévenus, avec le motif.',
        };

        return [
            ...! $session->is_published && ! $session->hasStarted() ? [RecordAction::permitted('publish', 'Publier la session', route('admin.seminars.publish', $session), $session, 'publish', 'success',
                confirm: 'La session paraît au calendrier du portail et de l’application, et ses inscriptions s’ouvrent'
                    .($session->fee() ? ' (paiement en ligne de '.Money::xof($session->fee()).').' : ', sans paiement en ligne : vous confirmerez chaque inscription.'),
                warning: blank($session->title_en) ? 'Le titre anglais est encore à fournir : les visiteurs anglophones verront le titre français.' : null)] : [],
            ...$session->is_published ? [RecordAction::permitted('unpublish', 'Retirer du calendrier', route('admin.seminars.unpublish', $session), $session, 'publish',
                confirm: 'La session n’est plus affichée et ses inscriptions se ferment. Les inscriptions déjà faites restent, et leurs inscrits ne sont pas prévenus.')] : [],
            ...! $session->hasStarted() ? [RecordAction::permitted('cancel', 'Annuler la session', route('admin.seminars.cancel', $session), $session, 'cancel', 'error', reason: true,
                confirm: 'L’annulation est définitive : la session ne se modifie plus et reste affichée, marquée annulée, jusqu’à sa fin.',
                reasonHint: 'lu par les inscrits', reasonHelp: 'Ce texte est envoyé par e-mail, dans le portail et sur l’application à chaque inscrit. N’y mettez aucune note interne.',
                warning: $warning, dismiss: 'Ne pas annuler', reasonMax: 500)] : [],
        ];
    }
}

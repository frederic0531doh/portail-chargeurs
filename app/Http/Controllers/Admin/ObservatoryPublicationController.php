<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Observatory\CreatePublication;
use App\Actions\Observatory\DeletePublication;
use App\Actions\Observatory\PublishPublication;
use App\Actions\Observatory\ReplacePublicationFile;
use App\Actions\Observatory\RestorePublication;
use App\Actions\Observatory\UnpublishPublication;
use App\Actions\Observatory\UpdatePublication;
use App\Enums\PublicationKind;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReplacePublicationFileRequest;
use App\Http\Requests\Admin\SavePublicationRequest;
use App\Models\ActivityLog;
use App\Models\ObservatoryPublication;
use App\Support\Admin\PublicationEvent;
use App\Support\Admin\PublicationState;
use App\Support\DisplayDate;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Publications de l'Observatoire (rôle editor) : bulletins, études et rapports en PDF, déposés non publiés et réservés
 * aux chargeurs connectés, puis publiés (App\Actions\Observatory). Aucune publication n'est écrite à la place de l'OIC.
 */
class ObservatoryPublicationController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $state = PublicationState::tryFrom((string) $request->query('statut'));
        $kind = PublicationKind::tryFrom((string) $request->query('type'));
        $term = is_string($value = $request->query('q')) ? str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($value)) : '';

        $publications = ObservatoryPublication::query()
            ->when($state, fn (Builder $query) => $state->filter($query))
            ->when($kind, fn (Builder $query) => $query->where('kind', $kind))
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereRaw("title_fr like ? escape '!'", ["%{$term}%"])
                ->orWhereRaw("title_en like ? escape '!'", ["%{$term}%"])))
            ->when($state === PublicationState::Withdrawn, fn (Builder $query) => $query->orderByDesc('deleted_at'))
            ->orderByRaw('published_at is null desc')->orderByDesc('published_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE)->withQueryString();

        return view('admin.observatory.publications.index', [
            'publications' => $publications,
            'state' => $state,
            'counts' => PublicationState::counts(),
            'kind' => $kind,
            'kinds' => PublicationKind::options(),
            'filtered' => $state !== null || $kind !== null || $term !== '',
        ]);
    }

    public function create(): View
    {
        return view('admin.observatory.publications.form', ['publication' => null, 'kinds' => PublicationKind::options()]);
    }

    public function store(SavePublicationRequest $request, CreatePublication $action): RedirectResponse
    {
        $publication = $action->handle($request->user(), $request->publication());

        return redirect()->route('admin.observatory.publications.show', $publication)
            ->with('success', 'Publication déposée, non publiée : publiez-la pour la proposer au téléchargement.');
    }

    public function show(ObservatoryPublication $publication): View
    {
        return view('admin.observatory.publications.show', [
            'publication' => $publication,
            'state' => PublicationState::of($publication),
            'hasFile' => $publication->hasFile(),
            'events' => ActivityLog::query()->with('user')->whereMorphedTo('subject', $publication)
                ->whereIn('action', PublicationEvent::cases())->latest('id')->limit(50)->get(),
        ]);
    }

    /** Fichier lu par l'agent, publié ou non (policy `view` sur la route). */
    public function download(ObservatoryPublication $publication): StreamedResponse
    {
        return $publication->download();
    }

    public function edit(ObservatoryPublication $publication): View
    {
        return view('admin.observatory.publications.form', ['publication' => $publication, 'kinds' => PublicationKind::options()]);
    }

    public function update(SavePublicationRequest $request, ObservatoryPublication $publication, UpdatePublication $action): RedirectResponse
    {
        $changed = $action->handle($publication, $request->user(), $request->publication());

        return redirect()->route('admin.observatory.publications.show', $publication)
            ->with($changed ? 'success' : 'info', $changed ? 'Publication enregistrée.' : 'Aucune modification.');
    }

    public function replaceFile(ReplacePublicationFileRequest $request, ObservatoryPublication $publication, ReplacePublicationFile $action): RedirectResponse
    {
        $action->handle($publication, $request->user(), $request->file('file'));

        return redirect()->route('admin.observatory.publications.show', $publication)->with('success', $publication->is_published
            ? 'Fichier remplacé : le nouveau fichier est aussitôt proposé au téléchargement, à la même adresse.'
            : 'Fichier remplacé.');
    }

    /** Refus `observatory.file_missing` : aucun fichier à proposer. */
    public function publish(Request $request, ObservatoryPublication $publication, PublishPublication $action): RedirectResponse
    {
        try {
            $changed = $action->handle($publication, $request->user());
        } catch (PortailException $e) {
            return redirect()->route('admin.observatory.publications.show', $publication)->with('error', $e->getMessage());
        }

        $publication->refresh();
        $message = $publication->published_at?->isFuture()
            ? 'Publication programmée : elle paraîtra le '.DisplayDate::format($publication->published_at, 'DD/MM/YYYY').'.'
            : 'Publication publiée : elle est proposée '.($publication->is_public ? 'à tous les visiteurs.' : 'aux chargeurs connectés.');

        return redirect()->route('admin.observatory.publications.show', $publication)
            ->with($changed ? 'success' : 'info', $changed ? $message : 'Aucune modification.');
    }

    public function unpublish(Request $request, ObservatoryPublication $publication, UnpublishPublication $action): RedirectResponse
    {
        $changed = $action->handle($publication, $request->user());

        return redirect()->route('admin.observatory.publications.show', $publication)
            ->with($changed ? 'success' : 'info', $changed ? 'Publication retirée : elle n’est plus proposée au téléchargement.' : 'Aucune modification.');
    }

    public function destroy(Request $request, ObservatoryPublication $publication, DeletePublication $action): RedirectResponse
    {
        $action->handle($publication, $request->user());

        return redirect()->route('admin.observatory.index')->with('success', 'Publication « '.$publication->title_fr.' » supprimée.');
    }

    /** Publication retirée (liée avec `withTrashed()`), rétablie **non publiée** : l'éditeur la republie explicitement. */
    public function restore(Request $request, ObservatoryPublication $publication, RestorePublication $action): RedirectResponse
    {
        $restored = $action->handle($publication, $request->user());

        return redirect()->route('admin.observatory.publications.show', $publication)->with($restored ? 'success' : 'info', $restored
            ? 'Publication « '.$publication->title_fr.' » rétablie, non publiée : elle n’est proposée à personne tant que vous ne la publiez pas de nouveau.'
            : 'Aucune modification : la publication n’était pas retirée.');
    }
}

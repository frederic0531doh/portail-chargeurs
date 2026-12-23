<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Document\CreateDocument;
use App\Actions\Document\DeleteDocument;
use App\Actions\Document\PublishDocument;
use App\Actions\Document\ReplaceDocumentFile;
use App\Actions\Document\UnpublishDocument;
use App\Actions\Document\UpdateDocument;
use App\Enums\DocumentKind;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReplaceDocumentFileRequest;
use App\Http\Requests\Admin\SaveDocumentRequest;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\Service;
use App\Support\Admin\DocumentEvent;
use App\Support\Admin\DocumentState;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Documents à télécharger (rôle editor) : procédures, guides, formulaires et textes réglementaires. Dépôt non publié,
 * modification, remplacement du fichier, publication, retrait de la publication et retrait du document
 * (App\Actions\Document). Aucun document n'est déposé à la place de l'OIC.
 */
class DocumentController extends Controller
{
    private const PER_PAGE = 25;

    /** Filtre « sans fiche » (?fiche=). */
    public const WITHOUT_SERVICE = 'sans-fiche';

    public function index(Request $request): View
    {
        $filter = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : '';
        $state = DocumentState::tryFrom($filter('statut'));
        $kind = DocumentKind::tryFrom($filter('type'));
        $services = $this->services();
        $service = $filter('fiche');
        $service = $service === self::WITHOUT_SERVICE || $services->has($service) ? $service : '';
        $term = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filter('q'));

        $documents = Document::query()
            ->with('service:id,slug,code,title_fr')
            ->when($state, fn (Builder $query) => $state->filter($query))
            ->when($kind, fn (Builder $query) => $query->where('kind', $kind))
            ->when($service === self::WITHOUT_SERVICE, fn (Builder $query) => $query->whereNull('service_id'))
            ->when($service !== '' && $service !== self::WITHOUT_SERVICE, fn (Builder $query) => $query->where('service_id', $services[$service]->id))
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereRaw("title_fr like ? escape '!'", ["%{$term}%"])
                ->orWhereRaw("title_en like ? escape '!'", ["%{$term}%"])))
            ->orderBy('title_fr')->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.documents.index', [
            'documents' => $documents,
            'state' => $state,
            'counts' => DocumentState::counts(),
            'kind' => $kind,
            'kinds' => DocumentKind::options(),
            'service' => $service,
            'serviceOptions' => [self::WITHOUT_SERVICE => 'Sans fiche', ...$this->serviceOptions($services)],
            'filtered' => $state !== null || $kind !== null || $service !== '' || $term !== '',
        ]);
    }

    public function create(): View
    {
        return view('admin.documents.form', $this->formData(null));
    }

    public function store(SaveDocumentRequest $request, CreateDocument $action): RedirectResponse
    {
        $document = $action->handle($request->user(), $request->document());

        return redirect()->route('admin.documents.show', $document)
            ->with('success', 'Document déposé, non publié : publiez-le pour le proposer au téléchargement.');
    }

    public function show(Document $document): View
    {
        $document->load('service:id,slug,code,title_fr');

        return view('admin.documents.show', [
            'document' => $document,
            'state' => DocumentState::of($document),
            'hasFile' => $document->hasFile(),
            'services' => $this->services(),
            'events' => ActivityLog::query()->with('user')->whereMorphedTo('subject', $document)
                ->whereIn('action', DocumentEvent::cases())->latest('id')->limit(50)->get(),
        ]);
    }

    /** Fichier lu par l'agent, publié ou non (Document::download(), après `viewAny` sur la route). */
    public function download(Document $document): StreamedResponse
    {
        return $document->download();
    }

    public function edit(Document $document): View
    {
        return view('admin.documents.form', $this->formData($document));
    }

    /** Refus `service.document_elsewhere` : passer d'une fiche à une autre demande de détacher d'abord. */
    public function update(SaveDocumentRequest $request, Document $document, UpdateDocument $action): RedirectResponse
    {
        try {
            $changed = $action->handle($document, $request->user(), $request->document());
        } catch (ActionRefused $e) {
            return redirect()->route('admin.documents.edit', $document)->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.documents.show', $document)
            ->with($changed ? 'success' : 'info', $changed ? 'Document enregistré.' : 'Aucune modification.');
    }

    public function replaceFile(ReplaceDocumentFileRequest $request, Document $document, ReplaceDocumentFile $action): RedirectResponse
    {
        $action->handle($document, $request->user(), $request->file('file'));

        return redirect()->route('admin.documents.show', $document)->with('success', $document->is_published
            ? 'Fichier remplacé : le nouveau fichier est aussitôt proposé au téléchargement, à la même adresse.'
            : 'Fichier remplacé.');
    }

    /** Refus `document.file_missing` : aucun fichier présent à proposer. */
    public function publish(Request $request, Document $document, PublishDocument $action): RedirectResponse
    {
        try {
            $changed = $action->handle($document, $request->user());
        } catch (ActionRefused $e) {
            return redirect()->route('admin.documents.show', $document)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.documents.show', $document)
            ->with($changed ? 'success' : 'info', $changed ? 'Document publié : il est proposé au téléchargement.' : 'Aucune modification.');
    }

    public function unpublish(Request $request, Document $document, UnpublishDocument $action): RedirectResponse
    {
        $changed = $action->handle($document, $request->user());

        return redirect()->route('admin.documents.show', $document)
            ->with($changed ? 'success' : 'info', $changed ? 'Document retiré de la publication.' : 'Aucune modification.');
    }

    public function destroy(Request $request, Document $document, DeleteDocument $action): RedirectResponse
    {
        $action->handle($document, $request->user());

        return redirect()->route('admin.documents.index')->with('success', 'Document « '.$document->title_fr.' » supprimé.');
    }

    /** @return array<string, mixed> */
    private function formData(?Document $document): array
    {
        $document?->load('service:id,slug');

        return [
            'document' => $document,
            'kinds' => DocumentKind::options(),
            'serviceOptions' => $this->serviceOptions($this->services()),
        ];
    }

    /** @return Collection<string, Service> les 12 fiches, par `slug`, dans l'ordre du portail */
    private function services(): Collection
    {
        return Service::query()->orderBy('position')->orderBy('id')->get(['id', 'slug', 'code', 'title_fr'])->keyBy('slug');
    }

    /**
     * @param  Collection<string, Service>  $services
     * @return array<string, string> slug => libellé
     */
    private function serviceOptions(Collection $services): array
    {
        return $services->map(fn (Service $service) => trim($service->code.' — '.$service->title_fr, ' —'))->all();
    }
}

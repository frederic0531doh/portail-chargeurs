<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Service\PublishService;
use App\Actions\Service\ReorderServices;
use App\Actions\Service\UnpublishService;
use App\Actions\Service\UpdateService;
use App\Enums\ServiceCategory;
use App\Http\Controllers\Admin\Concerns\ReturnsToServiceSheet;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateServiceRequest;
use App\Models\Document;
use App\Models\Service;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Fiches services (rôle editor) : les 12 fiches, dans l'ordre du portail, et leur contenu (textes FR / EN, étapes,
 * pièces, questions, documents). Textes et réglages (UpdateService), ordre (ReorderServices) et publication
 * (PublishService, UnpublishService) ; étapes, pièces, questions et documents ont leurs contrôleurs. Aucune fiche ne se
 * crée ni ne se supprime, et aucun texte n'est écrit à la place de l'OIC.
 */
class ServiceController extends Controller
{
    use ReturnsToServiceSheet;

    /** @var array<string, string> filtre de publication => libellé */
    private const PUBLICATION = ['publiee' => 'Publiée', 'masquee' => 'Masquée'];

    public function index(Request $request): View
    {
        $category = is_string($value = $request->query('categorie')) ? ServiceCategory::tryFrom($value) : null;
        $publication = is_string($value = $request->query('publication')) && isset(self::PUBLICATION[$value]) ? $value : null;

        $services = Service::query()
            ->with(['steps', 'requirements'])
            ->withCount(['steps', 'requirements', 'faqs', 'documents'])
            ->when($category, fn (Builder $query) => $query->where('category', $category))
            ->when($publication, fn (Builder $query) => $query->where('is_published', $publication === 'publiee'))
            ->orderBy('position')->orderBy('id')
            ->get();

        return view('admin.services.index', [
            'services' => $services,
            'order' => Service::query()->orderBy('position')->orderBy('id')->get(['uuid', 'code', 'title_fr']),
            'category' => $category,
            'categories' => ServiceCategory::options(),
            'publication' => $publication,
            'publications' => self::PUBLICATION,
            'filtered' => $category !== null || $publication !== null,
        ]);
    }

    public function show(Service $service): View
    {
        $service->load(['steps', 'requirements', 'faqs', 'documents' => fn ($query) => $query->orderBy('title_fr')]);
        $siblings = Service::query()->orderBy('position')->orderBy('id')->pluck('slug')->values();
        $index = $siblings->search($service->slug);

        return view('admin.services.show', [
            'service' => $service,
            'previous' => $index > 0 ? $siblings[$index - 1] : null,
            'next' => $siblings[$index + 1] ?? null,
            'unlinkedDocuments' => Document::query()->whereNull('service_id')->orderBy('title_fr')->orderBy('id')->get(['uuid', 'title_fr', 'kind', 'path']),
        ]);
    }

    public function edit(Service $service): View
    {
        $service->load(['steps', 'requirements']);

        return view('admin.services.edit', [
            'service' => $service,
            'icons' => $this->iconOptions($service),
        ]);
    }

    public function update(UpdateServiceRequest $request, Service $service, UpdateService $action): RedirectResponse
    {
        $changed = $action->handle($service, $request->user(), $request->validated());

        return $this->backToSheet($service, $changed, 'Fiche « '.$service->title_fr.' » enregistrée.');
    }

    /** Liste complète des `uuid` des fiches, dans le nouvel ordre. */
    public function reorder(Request $request, ReorderServices $action): RedirectResponse
    {
        $changed = $action->handle($request->user(), $request->input('uuids', []));

        return redirect()->route('admin.services.index')
            ->with($changed ? 'success' : 'info', $changed ? 'Ordre des fiches enregistré.' : 'Aucune modification.');
    }

    public function publish(Request $request, Service $service, PublishService $action): RedirectResponse
    {
        return $this->backToSheet($service, $action->handle($service, $request->user()), 'Fiche « '.$service->title_fr.' » publiée sur le portail et dans l’application.');
    }

    public function unpublish(Request $request, Service $service, UnpublishService $action): RedirectResponse
    {
        return $this->backToSheet($service, $action->handle($service, $request->user()), 'Fiche « '.$service->title_fr.' » masquée sur le portail et dans l’application.');
    }

    /**
     * Icônes permises (UpdateService::ICONS, ou la valeur actuelle), avec la fiche qui l'emploie aujourd'hui.
     *
     * @return array<string, string> clé => libellé
     */
    private function iconOptions(Service $service): array
    {
        $usedBy = Service::query()->whereNotNull('icon')->pluck('code', 'icon');

        return collect([...UpdateService::ICONS, ...array_filter([$service->icon])])->unique()
            ->mapWithKeys(fn (string $icon) => [$icon => $icon.($usedBy->has($icon) ? ' (icône de '.$usedBy[$icon].')' : '')])
            ->all();
    }
}

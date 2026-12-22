<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ServiceCategory;
use App\Http\Controllers\Controller;
use App\Models\Service;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Fiches services (rôle editor) : les 12 fiches, dans l'ordre du portail, et leur contenu (textes FR / EN, étapes,
 * pièces, questions, documents). Consultation seulement : aucune action métier d'écriture n'existe encore.
 */
class ServiceController extends Controller
{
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
        ]);
    }
}

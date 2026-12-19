<?php

namespace App\Http\Controllers\Portail;

use App\Enums\ServiceCategory;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\Catalog;
use App\Models\Notice;
use App\Models\Service;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class HomeController extends Controller
{
    /** Noms courts du bandeau défilant (lang/{fr,en}/portail.php, `services`). À défaut, le titre de la fiche. */
    private const SHORT_NAMES = [
        'bsc' => 'bsc', 'dut' => 'dut', 'fret' => 'fret', 'geolocalisation' => 'geo', 'parcs' => 'parc',
        'entrepot-sous-douane' => 'erd', 'transit' => 'transit', 'escorte' => 'esc', 'carte-chargeur' => 'carte',
        'sysanev' => 'sysanev', 'seminaires' => 'form', 'observatoire' => 'otl',
    ];

    /** Raccourcis sous la recherche (`home.quick`), affichés si la fiche est publiée. */
    private const QUICK_LINKS = ['bsc', 'dut', 'geolocalisation', 'parcs'];

    private const MAX_NOTICES = 6;

    public function __invoke(Request $request, Catalog $published): View
    {
        $search = $request->query('q');
        $search = is_string($search) ? Str::limit(trim($search), 100, '') : '';

        $catalog = $published->all();
        $services = $search === '' ? $catalog : $this->search($catalog, $search);

        return view('portail.home', [
            'catalog' => $catalog,
            'services' => $services,
            'search' => $search,
            'tabs' => $this->tabs($services),
            'shortNames' => self::SHORT_NAMES,
            'quickLinks' => array_intersect(self::QUICK_LINKS, $catalog->pluck('slug')->all()),
            // Les plus récents d'abord ; sans date de début, la date de création fait foi.
            'notices' => Notice::current()->orderByRaw('coalesce(starts_at, created_at) desc')->orderBy('id')->limit(self::MAX_NOTICES)->get(),
        ]);
    }

    /**
     * Fiches dont le titre, le sigle, le résumé ou un document publié contient tous les mots saisis,
     * sans tenir compte des accents ni des majuscules.
     *
     * @param  Collection<int, Service>  $catalog
     * @return Collection<int, Service>
     */
    private function search(Collection $catalog, string $search): Collection
    {
        $normalize = fn (string $text) => Str::lower(Str::ascii($text));
        $words = preg_split('/\s+/', $normalize($search), -1, PREG_SPLIT_NO_EMPTY);

        $catalog->load(['documents' => fn ($query) => $query->where('is_published', true)]);

        return $catalog->filter(function (Service $service) use ($normalize, $words) {
            $text = $normalize(implode(' ', [
                $service->code, $service->title_fr, $service->title_en, $service->summary_fr, $service->summary_en,
                ...$service->documents->pluck('title_fr'), ...$service->documents->pluck('title_en'),
            ]));

            return collect($words)->every(fn (string $word) => str_contains($text, $word));
        });
    }

    /**
     * Catégories et nombre de fiches affichées dans chacune.
     *
     * @param  Collection<int, Service>  $services
     * @return array<string, string>
     */
    private function tabs(Collection $services): array
    {
        $tabs = ['all' => __('portail.home.categories.all').' · '.$services->count()];

        foreach (ServiceCategory::cases() as $category) {
            $tabs[$category->value] = __('portail.home.categories.'.$category->value).' · '.$services->where('category', $category)->count();
        }

        return $tabs;
    }
}

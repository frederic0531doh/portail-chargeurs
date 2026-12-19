<?php

namespace App\Http\Controllers\Portail;

use App\Actions\Account\RegisterShipper;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\Catalog;
use App\Models\Faq;
use App\Models\Service;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;

/** Page Aide : coordonnées de l'OIC, questions fréquentes, fiches et démarches de compte. */
class HelpController extends Controller
{
    public function __invoke(Catalog $catalog): View
    {
        return view('portail.help', [
            'groups' => $this->groups($catalog),
            'registrationOpen' => RegisterShipper::isOpen(),
        ]);
    }

    /**
     * Questions publiées : les générales d'abord, puis celles de chaque fiche publiée, dans l'ordre du catalogue.
     *
     * @return Collection<int, array{service: ?Service, faqs: Collection<int, Faq>}>
     */
    private function groups(Catalog $catalog): Collection
    {
        $faqs = Faq::query()->where('is_published', true)->orderBy('position')->orderBy('id')->get()
            ->filter(fn (Faq $faq) => Catalog::isProvided($faq->question_fr))
            ->groupBy(fn (Faq $faq) => $faq->service_id ?? 0);

        // Une question d'un service dépublié ou supprimé ne correspond à aucune fiche du catalogue : elle est écartée.
        return collect([null, ...$catalog->all()])
            ->map(fn (?Service $service) => ['service' => $service, 'faqs' => $faqs->get($service?->id ?? 0, collect())->values()])
            ->filter(fn (array $group) => $group['faqs']->isNotEmpty())
            ->values();
    }
}

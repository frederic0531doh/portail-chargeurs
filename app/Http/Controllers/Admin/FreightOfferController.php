<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Freight\ModerateFreightOffer;
use App\Enums\FreightOfferStatus;
use App\Enums\TruckType;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Models\FreightOffer;
use App\Support\Admin\CsvExport;
use App\Support\Admin\FreightRegister;
use App\Support\Admin\RecordAction;
use App\Support\Admin\TableSort;
use App\Support\DisplayDate;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Offres de fret publiées par les chargeurs, leurs propositions, et retrait de la place de marché par l'OIC avec un motif
 * (App\Actions\Freight\ModerateFreightOffer). Les brouillons restent privés.
 */
class FreightOfferController extends Controller
{
    private const PER_PAGE = 25;

    private const SORTABLE = ['reference', 'published_at', 'pickup_date', 'closing_at'];

    public function index(Request $request): View
    {
        $sort = TableSort::from($request, self::SORTABLE, 'published_at', 'desc');
        [$filtered, $status, $filters] = $this->filters($request);

        return view('admin.freight.index', [
            'offers' => $sort->apply($filtered()->with('organization')
                ->withCount(['proposals', 'pendingProposals'])
                ->when($status, fn (Builder $query) => $query->where('freight_offers.status', $status)))->paginate(self::PER_PAGE),
            'sort' => $sort,
            'statuses' => $this->statuses(),
            'status' => $status,
            'counts' => $filtered()->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status')->all(),
            'filters' => $filters,
        ]);
    }

    /** Liste filtrée comme à l'écran (statut, recherche, camion, période), sans pagination. */
    public function export(Request $request): StreamedResponse
    {
        $sort = TableSort::from($request, self::SORTABLE, 'published_at', 'desc');
        [$filtered, $status] = $this->filters($request);
        $offers = $sort->apply($filtered()->with('organization')->withCount('proposals')
            ->when($status, fn (Builder $query) => $query->where('freight_offers.status', $status)));
        $date = fn ($at, string $format = 'DD/MM/YYYY HH:mm') => DisplayDate::format($at, $format);

        return CsvExport::download('offres-de-fret', [
            'Référence', 'Structure', 'Origine', 'Destination', 'Marchandise', 'Tonnage (t)', 'Type de camion', 'Enlèvement',
            'Clôture', 'Publiée le', 'Statut', 'Retirée par l’OIC', 'Propositions',
        ], $offers->lazy(200)->map(fn (FreightOffer $offer) => [
            $offer->reference, $offer->organization->legal_name, $offer->origin, $offer->destination, $offer->goods_type,
            FreightRegister::number($offer->weight_t), $offer->truck_type?->label(), $date($offer->pickup_date, 'DD/MM/YYYY'),
            $date($offer->closing_at), $date($offer->published_at ?? $offer->created_at), $offer->status->label(),
            FreightRegister::isModerated($offer) ? 'Oui' : 'Non', $offer->proposals_count,
        ]));
    }

    public function show(string $offer): View
    {
        $offer = $this->find($offer);
        $offer->load([
            'organization', 'creator', 'statusHistories.user',
            'proposals' => fn ($query) => $query->with('organization')->orderBy('created_at')->orderBy('id'),
        ]);

        return view('admin.freight.show', [
            'offer' => $offer,
            'actions' => [
                RecordAction::transition('moderate', 'Retirer l’offre', route('admin.freight.moderate', $offer), $offer, 'moderate', FreightOfferStatus::Cancelled, 'error', reason: true,
                    confirm: 'L’offre quitte aussitôt la place de marché. Les propositions en attente sont refusées et leurs transporteurs prévenus.',
                    from: [FreightOfferStatus::Open],
                    reasonHint: 'communiqué à la structure',
                    reasonHelp: 'Ce texte est envoyé par e-mail et dans le portail aux membres actifs de la structure, et reste visible dans son dossier. N’y mettez aucune note interne.',
                    warning: 'Le retrait est définitif : l’offre ne pourra pas être remise en ligne par l’OIC.',
                    dismiss: 'Ne pas retirer'),
            ],
        ]);
    }

    public function moderate(ReasonRequest $request, string $offer, ModerateFreightOffer $action): RedirectResponse
    {
        $offer = $this->find($offer);
        $response = redirect()->route('admin.freight.show', $offer);

        try {
            $action->handle($offer, $request->user(), $request->reason());
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        }

        return $response->with('success', "Offre {$offer->reference} retirée de la place de marché. La structure en est prévenue, avec le motif.");
    }

    /**
     * Requête filtrée (sans le statut, pour les compteurs des onglets), statut choisi et valeurs des filtres.
     *
     * @return array{0: callable(): Builder<FreightOffer>, 1: ?FreightOfferStatus, 2: array{q: string, camion: string, du: string, au: string}}
     */
    private function filters(Request $request): array
    {
        $filter = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : '';
        $status = FreightOfferStatus::tryFrom($filter('statut'));
        $status = in_array($status, $this->statuses(), true) ? $status : null;
        $truck = TruckType::tryFrom($filter('camion'));
        $term = mb_substr($filter('q'), 0, FreightRegister::SEARCH_LENGTH);

        $filtered = fn () => FreightRegister::publishedBetween(FreightRegister::offers(), $filter('du'), $filter('au'))
            ->when($term !== '', fn (Builder $query) => FreightRegister::searchOffers($query, $term))
            ->when($truck, fn (Builder $query) => $query->where('freight_offers.truck_type', $truck));

        return [$filtered, $status, ['q' => $term, 'camion' => $truck->value ?? '', 'du' => $filter('du'), 'au' => $filter('au')]];
    }

    /** @return list<FreightOfferStatus> */
    private function statuses(): array
    {
        return array_values(array_filter(FreightOfferStatus::cases(), fn (FreightOfferStatus $case) => $case !== FreightOfferStatus::Draft));
    }

    private function find(string $uuid): FreightOffer
    {
        return FreightRegister::offers()->where('uuid', $uuid)->firstOrFail();
    }
}

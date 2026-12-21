<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Freight\CancelFreightOffer;
use App\Actions\Freight\CloseFreightOffer;
use App\Actions\Freight\CreateFreightOffer;
use App\Actions\Freight\PublishFreightOffer;
use App\Actions\Freight\UpdateFreightOffer;
use App\Enums\FreightProposalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Freight\ListFreightOffersRequest;
use App\Http\Requests\Api\V1\Freight\ListMyFreightOffersRequest;
use App\Http\Requests\Api\V1\Freight\StoreFreightOfferRequest;
use App\Http\Requests\Api\V1\Freight\UpdateFreightOfferRequest;
use App\Http\Resources\V1\FreightOfferDetailResource;
use App\Http\Resources\V1\FreightOfferResource;
use App\Models\FreightOffer;
use App\Models\Organization;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Routes d'une offre : `can:view,offer` (routes/api.php) répond 404 à qui ne peut pas la lire, avant toute validation. */
class FreightOfferController extends Controller
{
    /** Place de marché : offres ouvertes des structures vérifiées, y compris les siennes (`is_mine`). */
    public function index(ListFreightOffersRequest $request): AnonymousResourceCollection
    {
        $query = $this->withListData(FreightOffer::query()->marketplace(), $request->user()->currentOrganization());
        $request->applyFilters($query);

        return FreightOfferResource::collection($request->paginate($query));
    }

    /** Offres de la structure active, tous statuts. Filtres `filter[status]` et `filter[q]`. */
    public function mine(ListMyFreightOffersRequest $request): AnonymousResourceCollection
    {
        $organization = $request->user()->currentOrganization();
        $query = $this->withListData($organization->freightOffers(), $organization);

        if ($statuses = $request->statuses()) {
            $query->whereIn('status', $statuses);
        }

        if ($term = $request->validated('filter.q')) {
            $query->search($term);
        }

        return FreightOfferResource::collection($request->paginate($query));
    }

    /** Nouveau brouillon (201), ou offre déjà créée avec le même `client_uuid` (200, sans modification). */
    public function store(StoreFreightOfferRequest $request, CreateFreightOffer $create): JsonResponse
    {
        $offer = $create->handle($request->user()->currentOrganization(), $request->user(), $request->validated());

        return $this->detail($offer)->response()->setStatusCode($offer->wasRecentlyCreated ? 201 : 200);
    }

    /** Offre complète : informations manquantes, proposition de la structure active, proposition retenue, actions. */
    public function show(FreightOffer $offer): FreightOfferDetailResource
    {
        return $this->detail($offer);
    }

    /** Enregistre quelques champs d'un brouillon. */
    public function update(UpdateFreightOfferRequest $request, FreightOffer $offer, UpdateFreightOffer $update): FreightOfferDetailResource
    {
        return $this->detail($update->handle($offer, $request->user(), $request->validated()));
    }

    /** Publie l'offre sur la place de marché, après un contrôle complet. */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function publish(Request $request, FreightOffer $offer, PublishFreightOffer $publish): FreightOfferDetailResource
    {
        return $this->detail($publish->handle($offer, $request->user()));
    }

    /** Annule un brouillon ou une offre ouverte ; les propositions en attente sont refusées. */
    public function cancel(Request $request, FreightOffer $offer, CancelFreightOffer $cancel): FreightOfferDetailResource
    {
        return $this->detail($cancel->handle($offer, $request->user()));
    }

    /** Clôture une offre attribuée, une fois le transport fait. */
    public function close(Request $request, FreightOffer $offer, CloseFreightOffer $close): FreightOfferDetailResource
    {
        return $this->detail($close->handle($offer, $request->user()));
    }

    /**
     * @template TQuery of Builder|Relation
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    private function withListData(Builder|Relation $query, ?Organization $active): Builder|Relation
    {
        return $query->with('organization')
            ->withCount(['proposals' => fn (Builder $proposals) => $proposals->where('status', '!=', FreightProposalStatus::Withdrawn)])
            ->withExists(['proposals as has_pending_proposal' => fn (Builder $proposals) => $proposals
                ->where('status', FreightProposalStatus::Pending)->where('organization_id', $active?->getKey())]);
    }

    private function detail(FreightOffer $offer): FreightOfferDetailResource
    {
        $offer->load(['organization', 'awardedProposal.organization'])
            ->loadCount(['proposals' => fn (Builder $proposals) => $proposals->where('status', '!=', FreightProposalStatus::Withdrawn)]);

        return new FreightOfferDetailResource($offer);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Freight\AcceptFreightProposal;
use App\Actions\Freight\RejectFreightProposal;
use App\Actions\Freight\SubmitFreightProposal;
use App\Actions\Freight\WithdrawFreightProposal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Freight\ListFreightProposalsRequest;
use App\Http\Requests\Api\V1\Freight\StoreFreightProposalRequest;
use App\Http\Resources\V1\FreightProposalResource;
use App\Models\FreightOffer;
use App\Models\FreightProposal;
use App\Support\Freight\FreightAbilities;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Propositions des transporteurs. `can:view,proposal` (routes/api.php) répond 404 hors des deux parties. */
class FreightProposalController extends Controller
{
    private const RELATIONS = ['organization', 'offer.organization'];

    /** Propositions d'une offre : toutes pour sa structure ; pour un transporteur, celles de ses structures. */
    public function index(Request $request, FreightOffer $offer): AnonymousResourceCollection
    {
        $user = $request->user();
        $query = $offer->proposals()->with(self::RELATIONS)->latest('id');

        if (! FreightAbilities::isMember($user, $offer->organization_id)) {
            $query->whereIn('organization_id', $user->organizations->modelKeys());
        }

        return FreightProposalResource::collection($query->get());
    }

    /** Propose un prix au nom de la structure active (transporteur). */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function store(StoreFreightProposalRequest $request, FreightOffer $offer, SubmitFreightProposal $submit): JsonResponse
    {
        $proposal = $submit->handle($offer, $request->user()->currentOrganization(), $request->user(), $request->validated());

        return $this->resource($proposal)->response()->setStatusCode(201);
    }

    /** Propositions de la structure active. Filtre `filter[status]`. */
    public function mine(ListFreightProposalsRequest $request): AnonymousResourceCollection
    {
        $query = FreightProposal::query()->whereBelongsTo($request->user()->currentOrganization())->with(self::RELATIONS);

        if ($statuses = $request->statuses()) {
            $query->whereIn('status', $statuses);
        }

        return FreightProposalResource::collection($request->paginate($query));
    }

    /** Accepte la proposition : l'offre est attribuée, les autres propositions en attente sont refusées. */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function accept(Request $request, FreightProposal $proposal, AcceptFreightProposal $accept): FreightProposalResource
    {
        return $this->resource($accept->handle($proposal, $request->user()));
    }

    /** Refuse la proposition, sans attribuer l'offre. */
    public function reject(Request $request, FreightProposal $proposal, RejectFreightProposal $reject): FreightProposalResource
    {
        return $this->resource($reject->handle($proposal, $request->user()));
    }

    /** Retire sa proposition (transporteur). */
    public function withdraw(Request $request, FreightProposal $proposal, WithdrawFreightProposal $withdraw): FreightProposalResource
    {
        return $this->resource($withdraw->handle($proposal, $request->user()));
    }

    private function resource(FreightProposal $proposal): FreightProposalResource
    {
        return new FreightProposalResource($proposal->load(self::RELATIONS));
    }
}

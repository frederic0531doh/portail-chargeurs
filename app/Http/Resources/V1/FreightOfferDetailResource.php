<?php

namespace App\Http\Resources\V1;

use App\Models\FreightOffer;
use App\Models\FreightProposal;
use App\Support\Freight\FreightAbilities;
use App\Support\Freight\FreightOfferFields;
use Illuminate\Http\Request;

/**
 * Détail d'une offre : attend en plus `awardedProposal.organization`.
 *
 * @mixin FreightOffer
 */
class FreightOfferDetailResource extends FreightOfferResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $active = $user?->currentOrganization();
        $awarded = $this->awardedProposal;

        $myProposal = $active === null || $active->getKey() === $this->organization_id ? null
            : $this->proposals()->with('organization')->where('organization_id', $active->getKey())->latest('id')->first();

        $seesAwarded = $awarded !== null && (FreightAbilities::isMember($user, $this->organization_id) || FreightAbilities::isMember($user, $awarded->organization_id));

        return [
            ...parent::toArray($request),
            'missing_fields' => $this->isEditable() ? FreightOfferFields::missing($this->resource) : [],
            'my_proposal' => $myProposal ? new FreightProposalResource($this->withOffer($myProposal)) : null,
            'awarded_proposal' => $seesAwarded ? new FreightProposalResource($this->withOffer($awarded)) : null,
        ];
    }

    private function withOffer(FreightProposal $proposal): FreightProposal
    {
        return $proposal->setRelation('offer', $this->resource);
    }
}

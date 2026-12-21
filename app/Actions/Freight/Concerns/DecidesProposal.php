<?php

namespace App\Actions\Freight\Concerns;

use App\Enums\FreightProposalStatus;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\FreightOffer;
use App\Models\FreightProposal;
use App\Models\User;

/** Décision du chargeur sur une proposition : offre verrouillée d'abord, proposition ensuite, droits relus. */
trait DecidesProposal
{
    use LocksFreight;

    private function lockForDecision(FreightProposal $proposal, User $user, string $ability, FreightProposalStatus $to): FreightOffer
    {
        $offer = $this->lock($proposal->offer()->withTrashed()->firstOrFail());
        $this->lockAs($user, $ability, $proposal);

        if ($proposal->status !== FreightProposalStatus::Pending) {
            throw new InvalidTransition($proposal, $proposal->status, $to);
        }

        if (! $offer->isReceivingProposals()) {
            throw ActionRefused::because('freight.offer_closed');
        }

        return $offer;
    }
}

<?php

namespace App\Actions\Freight\Concerns;

use App\Enums\FreightProposalStatus;
use App\Events\FreightProposalStatusChanged;
use App\Models\FreightOffer;
use App\Models\FreightProposal;
use App\Models\User;

/** Offre attribuée, annulée, expirée ou retirée : ses propositions encore en attente sont refusées. */
trait RejectsPendingProposals
{
    /** @param  User|null  $by  null : le système (expiration) */
    private function rejectPendingProposals(FreightOffer $offer, ?User $by): void
    {
        $offer->pendingProposals()->orderBy('id')->get()->each(function (FreightProposal $proposal) use ($by) {
            $proposal->transitionTo(FreightProposalStatus::Rejected, $by);
            FreightProposalStatusChanged::dispatch($proposal, FreightProposalStatus::Pending);
        });
    }
}

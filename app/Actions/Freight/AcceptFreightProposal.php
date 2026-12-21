<?php

namespace App\Actions\Freight;

use App\Actions\Freight\Concerns\DecidesProposal;
use App\Actions\Freight\Concerns\RejectsPendingProposals;
use App\Enums\FreightOfferStatus;
use App\Enums\FreightProposalStatus;
use App\Events\FreightOfferStatusChanged;
use App\Events\FreightProposalStatusChanged;
use App\Models\FreightProposal;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** pending → accepted (chargeur) : l'offre passe `awarded` et les autres propositions en attente sont refusées. */
class AcceptFreightProposal
{
    use DecidesProposal, RejectsPendingProposals;

    public function handle(FreightProposal $proposal, User $user): FreightProposal
    {
        return DB::transaction(function () use ($proposal, $user) {
            $offer = $this->lockForDecision($proposal, $user, 'accept', FreightProposalStatus::Accepted);

            $proposal->transitionTo(FreightProposalStatus::Accepted, $user);
            $offer->transitionTo(FreightOfferStatus::Awarded, $user, attributes: ['awarded_proposal_id' => $proposal->getKey()]);
            $this->rejectPendingProposals($offer, $user);

            FreightProposalStatusChanged::dispatch($proposal, FreightProposalStatus::Pending);
            FreightOfferStatusChanged::dispatch($offer, FreightOfferStatus::Open);

            return $proposal;
        });
    }
}

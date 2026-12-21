<?php

namespace App\Actions\Freight;

use App\Actions\Freight\Concerns\DecidesProposal;
use App\Enums\FreightProposalStatus;
use App\Events\FreightProposalStatusChanged;
use App\Models\FreightProposal;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** pending → rejected (chargeur), sans attribuer l'offre. */
class RejectFreightProposal
{
    use DecidesProposal;

    public function handle(FreightProposal $proposal, User $user): FreightProposal
    {
        return DB::transaction(function () use ($proposal, $user) {
            $this->lockForDecision($proposal, $user, 'reject', FreightProposalStatus::Rejected);
            $proposal->transitionTo(FreightProposalStatus::Rejected, $user);
            FreightProposalStatusChanged::dispatch($proposal, FreightProposalStatus::Pending);

            return $proposal;
        });
    }
}

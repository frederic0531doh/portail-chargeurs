<?php

namespace App\Actions\Freight;

use App\Actions\Freight\Concerns\LocksFreight;
use App\Enums\FreightProposalStatus;
use App\Events\FreightProposalStatusChanged;
use App\Models\FreightProposal;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** pending → withdrawn (transporteur). Offre verrouillée d'abord : un retrait et une acceptation simultanés ne passent pas tous deux. */
class WithdrawFreightProposal
{
    use LocksFreight;

    public function handle(FreightProposal $proposal, User $user): FreightProposal
    {
        return DB::transaction(function () use ($proposal, $user) {
            $this->lock($proposal->offer()->withTrashed()->firstOrFail());
            $this->lockAs($user, 'withdraw', $proposal)->transitionTo(FreightProposalStatus::Withdrawn, $user);
            FreightProposalStatusChanged::dispatch($proposal, FreightProposalStatus::Pending);

            return $proposal;
        });
    }
}

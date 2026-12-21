<?php

namespace App\Events;

use App\Enums\FreightProposalStatus;
use App\Models\FreightProposal;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Proposition envoyée (`from` nul), acceptée, refusée ou retirée ; après l'enregistrement. */
class FreightProposalStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public readonly FreightProposalStatus $status;

    public function __construct(public readonly FreightProposal $proposal, public readonly ?FreightProposalStatus $from = null)
    {
        $this->status = $proposal->status;
    }
}

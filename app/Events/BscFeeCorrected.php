<?php

namespace App\Events;

use App\Models\BscRequest;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Nouveau montant à payer. Une correction en « sans frais » émet BscStatusChanged : le BSC est validé. */
class BscFeeCorrected implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly BscRequest $bsc, public readonly int $amountXof) {}
}

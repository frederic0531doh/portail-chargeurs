<?php

namespace App\Events;

use App\Enums\BscStatus;
use App\Models\BscRequest;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Une seule fois par changement de statut, après l'enregistrement. */
class BscStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public readonly BscStatus $status;

    public function __construct(public readonly BscRequest $bsc, public readonly ?string $reason = null)
    {
        $this->status = $bsc->status;
    }
}

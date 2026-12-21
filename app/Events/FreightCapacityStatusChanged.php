<?php

namespace App\Events;

use App\Enums\FreightCapacityStatus;
use App\Models\FreightCapacity;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Une seule fois par changement de statut de camions disponibles, après l'enregistrement. */
class FreightCapacityStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public readonly FreightCapacityStatus $status;

    /** @param  string|null  $reason  motif d'un retrait par l'OIC */
    public function __construct(public readonly FreightCapacity $capacity, public readonly FreightCapacityStatus $from, public readonly ?string $reason = null)
    {
        $this->status = $capacity->status;
    }
}

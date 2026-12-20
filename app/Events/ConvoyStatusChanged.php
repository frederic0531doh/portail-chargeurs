<?php

namespace App\Events;

use App\Enums\ConvoyStatus;
use App\Models\Convoy;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Une seule fois par changement de statut, après l'enregistrement. */
class ConvoyStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public readonly ConvoyStatus $status;

    public function __construct(public readonly Convoy $convoy, public readonly ConvoyStatus $from)
    {
        $this->status = $convoy->status;
    }
}

<?php

namespace App\Events;

use App\Enums\DutStatus;
use App\Models\DutDocument;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Une seule fois par changement de statut, après l'enregistrement. */
class DutStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public readonly DutStatus $status;

    /** @param  string|null  $reason  motif d'une annulation par l'OIC */
    public function __construct(public readonly DutDocument $dut, public readonly ?string $reason = null)
    {
        $this->status = $dut->status;
    }
}

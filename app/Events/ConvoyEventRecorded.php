<?php

namespace App\Events;

use App\Models\ConvoyEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Point de passage, arrêt prolongé, sortie de corridor ou arrivée, après l'enregistrement. */
class ConvoyEventRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly ConvoyEvent $event) {}
}

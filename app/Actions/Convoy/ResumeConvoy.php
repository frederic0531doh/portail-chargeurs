<?php

namespace App\Actions\Convoy;

use App\Actions\Convoy\Concerns\LocksConvoy;
use App\Enums\ConvoyStatus;
use App\Events\ConvoyStatusChanged;
use App\Models\Convoy;
use Illuminate\Support\Facades\DB;

/** stopped → en_route (système) : plus aucun véhicule n'est en arrêt prolongé. */
class ResumeConvoy
{
    use LocksConvoy;

    public function handle(Convoy $convoy): Convoy
    {
        return DB::transaction(function () use ($convoy) {
            $this->lock($convoy);
            $convoy->transitionTo(ConvoyStatus::EnRoute);
            ConvoyStatusChanged::dispatch($convoy, ConvoyStatus::Stopped);

            return $convoy;
        });
    }
}

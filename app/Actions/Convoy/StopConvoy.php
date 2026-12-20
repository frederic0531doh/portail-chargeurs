<?php

namespace App\Actions\Convoy;

use App\Actions\Convoy\Concerns\LocksConvoy;
use App\Enums\ConvoyStatus;
use App\Events\ConvoyStatusChanged;
use App\Models\Convoy;
use Illuminate\Support\Facades\DB;

/** en_route → stopped (système) : un véhicule au moins est en arrêt prolongé. L'alerte est l'événement `long_stop`. */
class StopConvoy
{
    use LocksConvoy;

    public function handle(Convoy $convoy): Convoy
    {
        return DB::transaction(function () use ($convoy) {
            $this->lock($convoy);
            $convoy->transitionTo(ConvoyStatus::Stopped);
            ConvoyStatusChanged::dispatch($convoy, ConvoyStatus::EnRoute);

            return $convoy;
        });
    }
}

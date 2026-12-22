<?php

namespace App\Actions\Field;

use App\Actions\Field\Concerns\LocksField;
use App\Exceptions\ActionRefused;
use App\Models\ParkingStay;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Sortie d'un camion : l'occupation du parc diminue, sans descendre sous zéro. */
class CheckOutTruck
{
    use LocksField;

    public function handle(ParkingStay $stay, User $agent): ParkingStay
    {
        Gate::forUser($agent)->authorize('checkOut', $stay);

        return DB::transaction(function () use ($stay, $agent) {
            $parking = $stay->parking()->withTrashed()->firstOrFail();
            $this->lock($parking);
            $this->lock($stay);

            if (! $stay->isOpen()) {
                throw ActionRefused::because('parking.already_out');
            }

            $stay->forceFill(['checked_out_at' => now(), 'checked_out_by' => $agent->getKey()])->save();
            $parking->forceFill(['occupied' => max(0, $parking->occupied - 1)])->save();
            $parking->logActivity('parking.truck_checked_out', [
                'stay' => $stay->uuid,
                'field_request' => $stay->fieldRequest()->value('reference'),
            ], $agent);

            return $stay;
        });
    }
}

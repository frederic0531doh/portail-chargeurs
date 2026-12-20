<?php

namespace App\Actions\Convoy;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Attribue (ou retire, avec null) le boîtier GPS d'un véhicule. Réservé à l'OIC. */
class AssignVehicleTracker
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return ['tracker_id' => ['present', 'nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:\-]+$/']];
    }

    public function handle(Vehicle $vehicle, ?string $trackerId, User $by): Vehicle
    {
        Gate::forUser($by)->authorize('assignTracker', $vehicle);
        $trackerId = Validator::make(['tracker_id' => $trackerId === null ? null : trim($trackerId)], self::rules())->validate()['tracker_id'];

        return DB::transaction(function () use ($vehicle, $trackerId, $by) {
            $taken = $trackerId !== null && Vehicle::withTrashed()->where('tracker_id', $trackerId)->whereKeyNot($vehicle->getKey())->exists();

            if ($taken) {
                throw ValidationException::withMessages(['tracker_id' => __('domain.vehicle_tracker_taken')]);
            }

            $vehicle->forceFill(['tracker_id' => $trackerId])->save();
            $vehicle->logActivity('vehicle.tracker_assigned', ['tracked' => $trackerId !== null], $by);

            return $vehicle;
        });
    }
}

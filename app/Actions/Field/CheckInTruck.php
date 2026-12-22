<?php

namespace App\Actions\Field;

use App\Actions\Field\Concerns\ChecksConfirmedRequest;
use App\Actions\Field\Concerns\LocksField;
use App\Enums\FieldRequestType;
use App\Exceptions\ActionRefused;
use App\Models\FieldRequest;
use App\Models\Parking;
use App\Models\ParkingStay;
use App\Models\User;
use App\Support\Field\FieldRequestFields;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Entrée d'un camion dans un parc, avec ou sans réservation. L'occupation augmente sous verrou du parc. Refusée si le
 * parc est fermé ou plein (capacité connue), ou si le camion est déjà dans un parc.
 */
class CheckInTruck
{
    use ChecksConfirmedRequest, LocksField;

    public function handle(Parking $parking, User $agent, string $plate, ?FieldRequest $request = null): ParkingStay
    {
        Gate::forUser($agent)->authorize('checkIn', $parking);
        $plate = Validator::make(['plate' => Str::upper(Str::squish($plate))], ['plate' => ['required', ...FieldRequestFields::plateRules()]])->validate()['plate'];

        return DB::transaction(function () use ($parking, $agent, $plate, $request) {
            if ($request) {
                $this->lock($request);
                $this->ensureConfirmed($request, FieldRequestType::Parking);

                if (($request->details['parking_id'] ?? null) !== $parking->getKey()) {
                    throw ValidationException::withMessages(['field_request' => __('domain.parking_request_invalid')]);
                }
            }

            $this->lock($parking);

            match (true) {
                ! $parking->is_active => throw ActionRefused::because('parking.inactive'),
                $parking->isFull() => throw ActionRefused::because('parking.full'),
                ParkingStay::query()->where('plate', $plate)->whereNull('checked_out_at')->exists() => throw ActionRefused::because('parking.already_inside'),
                default => null,
            };

            $stay = new ParkingStay(['plate' => $plate, 'checked_in_at' => now()]);
            $stay->forceFill(['checked_in_by' => $agent->getKey()]);
            $stay->parking()->associate($parking);
            $stay->fieldRequest()->associate($request);
            $stay->save();

            $parking->increment('occupied');
            $parking->logActivity('parking.truck_checked_in', ['stay' => $stay->uuid, 'field_request' => $request?->reference], $agent);

            return $stay;
        });
    }
}

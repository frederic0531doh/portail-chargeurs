<?php

namespace App\Actions\Convoy;

use App\Enums\TruckType;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Convoy\ConvoyFields;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Nouveau véhicule de la structure. Le boîtier GPS est attribué ensuite par l'OIC (AssignVehicleTracker). */
class CreateVehicle
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'plate' => ['required', ...ConvoyFields::PLATE],
            'type' => ['sometimes', 'nullable', Rule::enum(TruckType::class)],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        return isset($input['plate']) && is_string($input['plate'])
            ? [...$input, 'plate' => Str::upper(Str::squish($input['plate']))]
            : $input;
    }

    /** @param  array<string, mixed>  $data */
    public function handle(Organization $organization, User $user, array $data): Vehicle
    {
        Gate::forUser($user)->authorize('manageFleet', $organization);
        $data = Validator::make(self::normalize($data), self::rules())->validate();

        return DB::transaction(function () use ($organization, $user, $data) {
            // Verrou sur la structure : deux envois simultanés ne créent pas deux fois la même immatriculation.
            Organization::query()->lockForUpdate()->findOrFail($organization->getKey());

            $taken = $organization->vehicles()->whereRaw("replace(replace(plate, ' ', ''), '-', '') = ?", [Vehicle::comparablePlate($data['plate'])])->exists();

            if ($taken) {
                throw ValidationException::withMessages(['plate' => __('domain.vehicle_plate_taken')]);
            }

            $vehicle = new Vehicle(['plate' => $data['plate'], 'type' => $data['type'] ?? null]);
            $vehicle->organization()->associate($organization);
            $vehicle->save();
            $vehicle->logActivity('vehicle.created', by: $user);

            return $vehicle;
        });
    }
}

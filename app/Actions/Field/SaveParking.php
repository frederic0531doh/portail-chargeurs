<?php

namespace App\Actions\Field;

use App\Enums\ParkingSite;
use App\Models\Parking;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Crée ou modifie un parc. Capacité, adresse, coordonnées et horaires restent vides tant que l'OIC ne les a pas fournis
 * (`[à fournir]`). L'occupation ne se saisit pas : elle suit les entrées et les sorties.
 */
class SaveParking
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'site' => ['required', Rule::enum(ParkingSite::class)],
            'address' => ['nullable', 'string', 'max:255'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'capacity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'opening_hours' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    public function handle(?Parking $parking, User $agent, array $data): Parking
    {
        Gate::forUser($agent)->authorize('manage', $parking ?? Parking::class);
        $data = Validator::make(Arr::only($data, array_keys(self::rules())), self::rules())->validate();

        return DB::transaction(function () use ($parking, $agent, $data) {
            $parking ??= new Parking;
            $creating = ! $parking->exists;
            $parking->fill($data);
            $fields = array_keys($parking->getDirty());

            if ($creating || $fields !== []) {
                $parking->save();
                $parking->logActivity($creating ? 'parking.created' : 'parking.updated', $creating ? [] : ['fields' => $fields], $agent);
            }

            return $creating ? $parking->refresh() : $parking;
        });
    }
}

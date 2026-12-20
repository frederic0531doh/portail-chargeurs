<?php

namespace Database\Factories;

use App\Enums\TruckType;
use App\Models\Organization;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vehicle> */
class VehicleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'plate' => fake()->unique()->bothify('####??##'),
            'type' => TruckType::ContainerCarrier,
        ];
    }

    /** Boîtier GPS attribué par l'OIC. */
    public function tracked(?string $trackerId = null): static
    {
        return $this->state(fn () => ['tracker_id' => $trackerId ?? 'TRK-'.fake()->unique()->numerify('######')]);
    }
}

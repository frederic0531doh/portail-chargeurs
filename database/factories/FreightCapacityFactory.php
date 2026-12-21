<?php

namespace Database\Factories;

use App\Enums\TruckType;
use App\Models\FreightCapacity;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FreightCapacity> */
class FreightCapacityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory()->verified()->carrier(),
            'origin' => 'Bouaké',
            'truck_type' => TruckType::Flatbed,
            'capacity_t' => 30,
            'trucks_count' => 1,
            'available_from' => now()->addDay(),
        ];
    }
}

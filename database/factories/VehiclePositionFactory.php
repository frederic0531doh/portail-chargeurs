<?php

namespace Database\Factories;

use App\Models\Vehicle;
use App\Models\VehiclePosition;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<VehiclePosition> */
class VehiclePositionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'lat' => fake()->latitude(5, 10),
            'lng' => fake()->longitude(-8, -3),
            'speed_kmh' => 60,
            'recorded_at' => now(),
        ];
    }
}

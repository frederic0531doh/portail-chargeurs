<?php

namespace Database\Factories;

use App\Enums\ParkingSite;
use App\Models\Parking;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Parking> */
class ParkingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Parc '.fake()->lastName(),
            'site' => ParkingSite::AbidjanPort,
        ];
    }
}

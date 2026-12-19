<?php

namespace Database\Factories;

use App\Models\FieldRequest;
use App\Models\Parking;
use App\Models\ParkingStay;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ParkingStay> */
class ParkingStayFactory extends Factory
{
    public function definition(): array
    {
        return [
            'field_request_id' => FieldRequest::factory(),
            'parking_id' => Parking::factory(),
            'plate' => fake()->bothify('####??##'),
            'checked_in_at' => now(),
        ];
    }
}

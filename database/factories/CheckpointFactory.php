<?php

namespace Database\Factories;

use App\Enums\CheckpointKind;
use App\Models\Checkpoint;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Checkpoint> */
class CheckpointFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->city(),
            'lat' => fake()->latitude(5, 10),
            'lng' => fake()->longitude(-8, -3),
            'radius_m' => 500,
            'kind' => CheckpointKind::City,
        ];
    }
}

<?php

namespace Database\Factories;

use App\Enums\TransportMode;
use App\Models\Indicator;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Indicator> */
class IndicatorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'mode' => TransportMode::Road,
            'key' => fake()->unique()->slug(2),
            'label_fr' => fake()->sentence(3),
            'period' => now()->format('Y-m'),
            'value' => fake()->randomFloat(2, 1, 100),
        ];
    }
}

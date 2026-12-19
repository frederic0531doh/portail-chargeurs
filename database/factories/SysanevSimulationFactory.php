<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\SysanevSimulation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SysanevSimulation> */
class SysanevSimulationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'external_id' => fake()->unique()->uuid(),
            'title' => fake()->sentence(3),
        ];
    }
}

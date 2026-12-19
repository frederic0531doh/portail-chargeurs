<?php

namespace Database\Factories;

use App\Models\Service;
use App\Models\ServiceStep;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ServiceStep> */
class ServiceStepFactory extends Factory
{
    public function definition(): array
    {
        return [
            'service_id' => Service::factory(),
            'position' => 1,
            'title_fr' => fake()->sentence(3),
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\Service;
use App\Models\ServiceRequirement;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ServiceRequirement> */
class ServiceRequirementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'service_id' => Service::factory(),
            'label_fr' => fake()->sentence(3),
        ];
    }
}

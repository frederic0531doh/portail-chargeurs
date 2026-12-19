<?php

namespace Database\Factories;

use App\Enums\ServiceCategory;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Service> */
class ServiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(2),
            'code' => strtoupper(fake()->unique()->lexify('??????')),
            'category' => ServiceCategory::Online,
            'title_fr' => fake()->sentence(3),
            'summary_fr' => fake()->sentence(),
            'icon' => 'bsc',
            'is_published' => true,
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\DutDocument;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DutDocument> */
class DutDocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'carrier_name' => fake()->company(),
            'origin' => 'Abidjan',
            'destination' => 'Bouaké',
            'goods_description' => fake()->sentence(3),
        ];
    }
}

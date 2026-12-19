<?php

namespace Database\Factories;

use App\Models\Convoy;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Convoy> */
class ConvoyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'origin' => 'Abidjan',
            'destination' => 'Bouaké',
        ];
    }
}

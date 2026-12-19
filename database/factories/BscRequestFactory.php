<?php

namespace Database\Factories;

use App\Enums\Packaging;
use App\Models\BscRequest;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BscRequest> */
class BscRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'vessel_name' => fake()->lastName(),
            'port_of_loading' => 'BEANR',
            'port_of_discharge' => 'CIABJ',
            'goods_description' => fake()->sentence(3),
            'packaging' => Packaging::Container40,
            'containers_count' => 2,
        ];
    }
}

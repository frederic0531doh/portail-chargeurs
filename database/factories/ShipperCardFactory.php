<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\ShipperCard;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ShipperCard> */
class ShipperCardFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
        ];
    }
}

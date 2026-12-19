<?php

namespace Database\Factories;

use App\Enums\FieldRequestType;
use App\Models\FieldRequest;
use App\Models\WarehouseLot;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WarehouseLot> */
class WarehouseLotFactory extends Factory
{
    public function definition(): array
    {
        return [
            'field_request_id' => FieldRequest::factory()->state(['type' => FieldRequestType::BondedWarehouse]),
            'description' => fake()->sentence(3),
        ];
    }
}

<?php

namespace Database\Factories;

use App\Enums\FieldRequestType;
use App\Models\FieldRequest;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FieldRequest> */
class FieldRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'type' => FieldRequestType::Parking,
            'requested_for' => now()->addDay(),
            'details' => [],
        ];
    }
}

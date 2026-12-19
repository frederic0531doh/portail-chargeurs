<?php

namespace Database\Factories;

use App\Models\BscRequest;
use App\Models\Organization;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Payment> */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'payable_type' => 'bsc_request',
            'payable_id' => BscRequest::factory(),
            'amount_xof' => fake()->numberBetween(1, 1000),
            'idempotency_key' => fake()->unique()->uuid(),
        ];
    }
}

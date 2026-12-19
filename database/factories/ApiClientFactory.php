<?php

namespace Database\Factories;

use App\Enums\ApiClientKind;
use App\Models\ApiClient;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ApiClient> */
class ApiClientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'kind' => ApiClientKind::Telemetry,
            'token_hash' => hash('sha256', fake()->unique()->uuid()),
        ];
    }
}

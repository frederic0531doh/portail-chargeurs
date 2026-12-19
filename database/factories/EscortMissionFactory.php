<?php

namespace Database\Factories;

use App\Enums\FieldRequestType;
use App\Models\EscortMission;
use App\Models\FieldRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EscortMission> */
class EscortMissionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'field_request_id' => FieldRequest::factory()->state(['type' => FieldRequestType::Escort]),
            'departure_at' => now()->addDay(),
        ];
    }
}

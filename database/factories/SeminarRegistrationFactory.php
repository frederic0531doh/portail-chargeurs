<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SeminarRegistration> */
class SeminarRegistrationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'seminar_session_id' => SeminarSession::factory(),
            'organization_id' => Organization::factory(),
            'participant_name' => fake()->name(),
            'participant_email' => fake()->safeEmail(),
        ];
    }
}

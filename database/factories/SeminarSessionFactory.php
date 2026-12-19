<?php

namespace Database\Factories;

use App\Enums\SeminarKind;
use App\Models\SeminarSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SeminarSession> */
class SeminarSessionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'kind' => SeminarKind::Seminar,
            'title_fr' => fake()->sentence(3),
            'city' => 'Abidjan',
            'starts_at' => now()->addMonth(),
            'capacity' => 20,
            'is_published' => true,
        ];
    }
}

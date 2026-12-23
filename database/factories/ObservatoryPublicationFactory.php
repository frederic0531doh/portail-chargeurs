<?php

namespace Database\Factories;

use App\Enums\PublicationKind;
use App\Models\ObservatoryPublication;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ObservatoryPublication> */
class ObservatoryPublicationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'kind' => PublicationKind::Bulletin,
            'title_fr' => fake()->sentence(3),
            'published_at' => now(),
            'is_published' => true,
            'is_public' => true,
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\Faq;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Faq> */
class FaqFactory extends Factory
{
    public function definition(): array
    {
        return [
            'question_fr' => fake()->sentence(),
            'answer_fr' => fake()->paragraph(),
            'is_published' => true,
        ];
    }
}

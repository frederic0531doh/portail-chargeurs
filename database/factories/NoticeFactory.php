<?php

namespace Database\Factories;

use App\Enums\NoticeKind;
use App\Models\Notice;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Notice> */
class NoticeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'kind' => NoticeKind::Info,
            'title_fr' => fake()->sentence(),
            'is_published' => true,
        ];
    }
}

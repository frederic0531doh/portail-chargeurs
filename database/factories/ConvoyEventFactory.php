<?php

namespace Database\Factories;

use App\Enums\ConvoyEventType;
use App\Models\Convoy;
use App\Models\ConvoyEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ConvoyEvent> */
class ConvoyEventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'convoy_id' => Convoy::factory(),
            'type' => ConvoyEventType::LongStop,
            'occurred_at' => now(),
        ];
    }
}

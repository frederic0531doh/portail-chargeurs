<?php

namespace Database\Factories;

use App\Enums\BroadcastChannel;
use App\Enums\NoticePushTarget;
use App\Models\NotificationBroadcast;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<NotificationBroadcast> */
class NotificationBroadcastFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title_fr' => fake()->sentence(4),
            'body_fr' => fake()->paragraph(),
            'channels' => [BroadcastChannel::Push],
            'target' => NoticePushTarget::All,
            'recipients' => 1,
        ];
    }
}

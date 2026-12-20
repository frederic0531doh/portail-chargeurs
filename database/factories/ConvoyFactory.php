<?php

namespace Database\Factories;

use App\Enums\ConvoyStatus;
use App\Models\Convoy;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Convoy> */
class ConvoyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'origin' => 'Abidjan',
            'destination' => 'Bouaké',
        ];
    }

    public function status(ConvoyStatus $status): static
    {
        return $this->state(fn () => [
            'status' => $status,
            'departed_at' => $status === ConvoyStatus::Planned || $status === ConvoyStatus::Cancelled ? null : now()->subHour(),
            'arrived_at' => $status === ConvoyStatus::Arrived ? now() : null,
        ]);
    }
}

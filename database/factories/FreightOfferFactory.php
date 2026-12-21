<?php

namespace Database\Factories;

use App\Enums\FreightOfferStatus;
use App\Enums\TruckType;
use App\Models\FreightOffer;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FreightOffer> */
class FreightOfferFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'origin' => 'San Pedro',
            'destination' => 'Man',
            'goods_type' => fake()->word(),
            'weight_t' => 28,
            'truck_type' => TruckType::Flatbed,
            'pickup_date' => now()->addWeek(),
        ];
    }

    /** Publiée sur la place de marché, clôture dans deux jours. */
    public function open(): static
    {
        return $this->state(fn () => ['status' => FreightOfferStatus::Open, 'published_at' => now(), 'closing_at' => now()->addDays(2)]);
    }
}

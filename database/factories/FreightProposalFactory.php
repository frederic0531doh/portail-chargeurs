<?php

namespace Database\Factories;

use App\Models\FreightOffer;
use App\Models\FreightProposal;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FreightProposal> */
class FreightProposalFactory extends Factory
{
    public function definition(): array
    {
        return [
            'freight_offer_id' => FreightOffer::factory(),
            'organization_id' => Organization::factory(),
            'price_xof' => fake()->numberBetween(1, 1000),
        ];
    }
}

<?php

namespace Database\Factories;

use App\Enums\OrganizationRole;
use App\Enums\ShipperProfile;
use App\Enums\VerificationStatus;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Organization> */
class OrganizationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'legal_name' => fake()->company(),
            'profile' => ShipperProfile::Importer,
            'ncc' => 'TEST-'.fake()->unique()->numerify('########'),
            'rccm' => 'TEST-'.fake()->numerify('########'),
            'verification_status' => VerificationStatus::Pending,
        ];
    }

    public function verified(): static
    {
        return $this->state(['verification_status' => VerificationStatus::Verified, 'verified_at' => now()]);
    }

    /** Transporteur routier : propose des camions dans la Bourse de Fret. */
    public function carrier(): static
    {
        return $this->state(['profile' => ShipperProfile::Carrier]);
    }

    public function withMember(User $user, OrganizationRole $role = OrganizationRole::Owner): static
    {
        return $this->afterCreating(fn (Organization $organization) => $organization->members()
            ->attach($user, ['role' => $role, 'accepted_at' => now()]));
    }
}

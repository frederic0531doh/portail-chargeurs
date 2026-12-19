<?php

namespace Database\Factories;

use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Enums\UserType;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /** Agent OIC, avec ses rôles. */
    public function staff(StaffRole ...$roles): static
    {
        return $this->state(['type' => UserType::Staff])
            ->afterCreating(fn (User $user) => $user->staffRoles()->createMany(array_map(fn ($role) => ['role' => $role], $roles)));
    }

    /** Chargeur rattaché à une structure : vérifiée par défaut, ou celle fournie. */
    public function inOrganization(?Organization $organization = null, OrganizationRole $role = OrganizationRole::Owner): static
    {
        return $this->afterCreating(fn (User $user) => $user->organizations()->attach(
            $organization ?? Organization::factory()->verified()->create(),
            ['role' => $role, 'accepted_at' => now()],
        ));
    }
}

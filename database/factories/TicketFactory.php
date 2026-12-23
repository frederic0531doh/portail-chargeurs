<?php

namespace Database\Factories;

use App\Enums\TicketStatus;
use App\Models\Organization;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Ticket> */
class TicketFactory extends Factory
{
    /** Ticket d'invité par défaut (sans structure ni compte). */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'locale' => 'fr',
            'subject' => fake()->sentence(3),
            'body' => fake()->paragraph(),
        ];
    }

    /** Ouvert par un chargeur, au nom de sa structure. */
    public function openedBy(User $user, Organization $organization): static
    {
        return $this->state(fn () => [
            'user_id' => $user->getKey(),
            'organization_id' => $organization->getKey(),
            'name' => $user->name,
            'email' => $user->email,
        ]);
    }

    public function status(TicketStatus $status): static
    {
        return $this->state(fn () => [
            'status' => $status,
            'resolved_at' => $status === TicketStatus::Resolved ? now() : null,
            'closed_at' => $status === TicketStatus::Closed ? now() : null,
        ]);
    }
}

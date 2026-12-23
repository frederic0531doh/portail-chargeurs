<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\Organization;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Tickets d'assistance, sans le statut : une action impossible au statut actuel donne 409, pas 403.
 * Côté chargeur : le demandeur et les membres de la structure du ticket (404 pour tout autre compte). Côté OIC : agents
 * `support` et `super_admin` actifs (User::hasStaffRole()). L'invité n'a pas de compte : son lien signé tient lieu de
 * droit (App\Support\Ticket\GuestTicketLink, ReplyToTicket::asGuest(), CloseTicket::asGuest()).
 */
class TicketPolicy extends OrganizationOwnedPolicy
{
    protected function staffRoles(): array
    {
        return [StaffRole::Support];
    }

    /** File de l'assistance. */
    public function viewAny(User $user): bool
    {
        return $this->agent($user);
    }

    /** @param  Ticket  $record */
    public function view(User $user, Model $record): Response
    {
        return match (true) {
            $user->isShipper() => $this->requesterSide($user, $record) ? Response::allow() : Response::denyAsNotFound(),
            default => $this->agent($user) ? Response::allow() : Response::denyAsNotFound(),
        };
    }

    // --- Chargeur ---

    /** Ouvrir un ticket au nom d'une structure : tout membre, quel que soit le statut de la structure. */
    public function create(User $user, Organization $organization): Response
    {
        return $user->isShipper() && $user->organizations->contains('id', $organization->getKey())
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function reply(User $user, Ticket $ticket): Response
    {
        return $this->requesterOnly($user, $ticket);
    }

    public function close(User $user, Ticket $ticket): Response
    {
        return $this->requesterOnly($user, $ticket);
    }

    // --- Agents de l'OIC ---

    /** Réponse visible par le demandeur. */
    public function answer(User $user, Ticket $ticket): bool
    {
        return $this->agent($user);
    }

    public function addNote(User $user, Ticket $ticket): bool
    {
        return $this->agent($user);
    }

    public function take(User $user, Ticket $ticket): bool
    {
        return $this->agent($user);
    }

    public function assign(User $user, Ticket $ticket): bool
    {
        return $this->agent($user);
    }

    public function resolve(User $user, Ticket $ticket): bool
    {
        return $this->agent($user);
    }

    /** Peut recevoir un ticket en assignation : agent actif `support` ou `super_admin`. */
    public static function canBeAssigned(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::Support);
    }

    private function requesterOnly(User $user, Ticket $ticket): Response
    {
        return match (true) {
            ! $user->isShipper() => $this->agent($user) ? Response::deny() : Response::denyAsNotFound(),
            $this->requesterSide($user, $ticket) => Response::allow(),
            default => Response::denyAsNotFound(),
        };
    }

    /** Demandeur, ou membre de la structure du ticket. */
    private function requesterSide(User $user, Ticket $ticket): bool
    {
        return ($ticket->user_id !== null && $ticket->user_id === $user->getKey())
            || ($ticket->organization_id !== null && $user->organizations->contains('id', $ticket->organization_id));
    }

    private function agent(User $user): bool
    {
        return $user->hasStaffRole(...$this->staffRoles());
    }
}

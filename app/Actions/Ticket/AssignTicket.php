<?php

namespace App\Actions\Ticket;

use App\Actions\Ticket\Concerns\HandlesTicket;
use App\Enums\TicketStatus;
use App\Events\TicketChanged;
use App\Exceptions\ActionRefused;
use App\Models\Ticket;
use App\Models\User;
use App\Policies\TicketPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Confie le ticket à un agent actif `support` ou `super_admin` (prévenu s'il n'est pas l'auteur). Un ticket reçu passe
 * `in_progress`. Ticket clos : `ticket.closed`.
 */
class AssignTicket
{
    use HandlesTicket;

    public function handle(Ticket $ticket, User $by, User $assignee): Ticket
    {
        Gate::forUser($by)->authorize('assign', $ticket);

        if (! TicketPolicy::canBeAssigned($assignee->fresh('staffRoles'))) {
            throw ActionRefused::because('ticket.invalid_assignee', status: 422);
        }

        return DB::transaction(function () use ($ticket, $by, $assignee) {
            $this->lockTicket($ticket);
            $this->ensureOpen($ticket);

            if ($ticket->assigned_to === $assignee->getKey()) {
                return $ticket;
            }

            $ticket->forceFill(['assigned_to' => $assignee->getKey()])->save();
            $ticket->logActivity('ticket.assigned', ['assignee' => $assignee->uuid], $by);
            TicketChanged::dispatch($ticket, TicketChanged::ASSIGNED, by: $by);

            if ($ticket->status === TicketStatus::Received) {
                $ticket->transitionTo(TicketStatus::InProgress, $by);
                TicketChanged::dispatch($ticket, TicketChanged::IN_PROGRESS, by: $by);
            }

            return $ticket;
        });
    }
}

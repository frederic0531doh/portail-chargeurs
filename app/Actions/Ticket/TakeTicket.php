<?php

namespace App\Actions\Ticket;

use App\Actions\Ticket\Concerns\HandlesTicket;
use App\Enums\TicketStatus;
use App\Events\TicketChanged;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Un agent prend le ticket (reprise comprise) : il lui est attribué, et un ticket reçu passe `in_progress`. */
class TakeTicket
{
    use HandlesTicket;

    public function handle(Ticket $ticket, User $agent): Ticket
    {
        Gate::forUser($agent)->authorize('take', $ticket);

        return DB::transaction(function () use ($ticket, $agent) {
            $this->lockTicket($ticket);
            $this->ensureOpen($ticket);

            if ($ticket->assigned_to === $agent->getKey() && $ticket->status !== TicketStatus::Received) {
                return $ticket;
            }

            $ticket->forceFill(['assigned_to' => $agent->getKey()])->save();
            $ticket->logActivity('ticket.taken', [], $agent);

            if ($ticket->status === TicketStatus::Received) {
                $ticket->transitionTo(TicketStatus::InProgress, $agent);
                TicketChanged::dispatch($ticket, TicketChanged::IN_PROGRESS, by: $agent);
            }

            return $ticket;
        });
    }
}

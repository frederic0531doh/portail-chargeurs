<?php

namespace App\Actions\Ticket;

use App\Enums\TicketStatus;
use App\Events\TicketChanged;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * L'agent déclare le ticket résolu (`received` ou `in_progress` → `resolved`). Sans réponse du demandeur pendant
 * `portail.tickets.auto_close_days`, il sera clos (CloseResolvedTickets) ; une réponse le rouvre.
 */
class ResolveTicket
{
    public function handle(Ticket $ticket, User $agent): Ticket
    {
        Gate::forUser($agent)->authorize('resolve', $ticket);

        return DB::transaction(function () use ($ticket, $agent) {
            $ticket->transitionTo(TicketStatus::Resolved, $agent, attributes: [
                'resolved_at' => now(),
                'assigned_to' => $ticket->assigned_to ?? $agent->getKey(),
            ]);
            TicketChanged::dispatch($ticket, TicketChanged::RESOLVED, by: $agent);

            return $ticket;
        });
    }
}

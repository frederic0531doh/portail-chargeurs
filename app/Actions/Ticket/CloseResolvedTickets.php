<?php

namespace App\Actions\Ticket;

use App\Enums\TicketStatus;
use App\Events\TicketChanged;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

/**
 * Système (commande `portail:close-tickets`) : clôt les tickets `resolved` depuis plus de `portail.tickets.auto_close_days`
 * sans réponse du demandeur (une réponse remet `resolved_at` à nul). Le demandeur est prévenu. Rejouable sans effet.
 */
class CloseResolvedTickets
{
    /** @return int tickets clos */
    public function handle(): int
    {
        $limit = now()->subDays(config('portail.tickets.auto_close_days'));
        $closed = 0;

        $due = Ticket::query()->where('status', TicketStatus::Resolved)->where('resolved_at', '<=', $limit);

        foreach ($due->lazyById(200) as $ticket) {
            $closed += DB::transaction(function () use ($ticket, $limit) {
                $fresh = Ticket::query()->lockForUpdate()->find($ticket->getKey());

                if ($fresh === null || $fresh->status !== TicketStatus::Resolved || $fresh->resolved_at === null || $fresh->resolved_at->greaterThan($limit)) {
                    return 0;
                }

                $fresh->transitionTo(TicketStatus::Closed, comment: 'auto', attributes: ['closed_at' => now()]);
                TicketChanged::dispatch($fresh, TicketChanged::AUTO_CLOSED);

                return 1;
            });
        }

        return $closed;
    }
}

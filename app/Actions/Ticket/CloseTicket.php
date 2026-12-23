<?php

namespace App\Actions\Ticket;

use App\Enums\TicketStatus;
use App\Events\TicketChanged;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Le demandeur clôt son ticket, depuis tout statut ouvert : chargeur (`handle`) ou invité par son lien signé
 * (`asGuest`). Définitif ; personne n'est prévenu. Déjà clos : `ticket.invalid_transition`.
 */
class CloseTicket
{
    public function handle(Ticket $ticket, User $user): Ticket
    {
        Gate::forUser($user)->authorize('close', $ticket);

        return $this->close($ticket, $user);
    }

    /** L'appelant a vérifié la signature du lien (route `signed`). */
    public function asGuest(Ticket $ticket): Ticket
    {
        ($ticket->isGuest() ? Response::allow() : Response::denyAsNotFound())->authorize();

        return $this->close($ticket, null);
    }

    private function close(Ticket $ticket, ?User $user): Ticket
    {
        return DB::transaction(function () use ($ticket, $user) {
            $ticket->transitionTo(TicketStatus::Closed, $user, attributes: ['closed_at' => now()]);
            TicketChanged::dispatch($ticket, TicketChanged::CLOSED, by: $user);

            return $ticket;
        });
    }
}

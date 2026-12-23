<?php

namespace App\Actions\Ticket;

use App\Actions\Ticket\Concerns\HandlesTicket;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Note interne d'un agent (`is_internal`), sans pièce jointe ni changement de statut. Jamais montrée au demandeur, ni
 * dans l'API, ni dans un e-mail ; aucune notification. Possible aussi sur un ticket clos.
 */
class AddTicketNote
{
    use HandlesTicket;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return self::messageRules();
    }

    public function handle(Ticket $ticket, User $agent, ?string $body): TicketMessage
    {
        Gate::forUser($agent)->authorize('addNote', $ticket);
        $body = $this->validated(['body' => $body], self::messageRules())['body'];

        return $this->withAttachment(null, function () use ($ticket, $agent, $body) {
            $this->lockTicket($ticket);
            $message = $this->addMessage($ticket, $agent, $body, internal: true, fromRequester: false);
            $ticket->logActivity('ticket.note_added', [], $agent);

            return $message;
        });
    }
}

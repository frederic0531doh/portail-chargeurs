<?php

namespace App\Actions\Ticket;

use App\Actions\Ticket\Concerns\HandlesTicket;
use App\Enums\TicketStatus;
use App\Events\TicketChanged;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

/**
 * Réponse visible d'un agent de l'assistance, pièce jointe facultative. Ticket reçu : il passe `in_progress` ; ticket sans
 * agent : il est attribué à l'auteur. Le demandeur est prévenu, avec le texte de la réponse. Ticket clos : `ticket.closed`.
 */
class AnswerTicket
{
    use HandlesTicket;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [...self::messageRules(), ...self::attachmentRules()];
    }

    public function handle(Ticket $ticket, User $agent, ?string $body, ?UploadedFile $attachment = null): TicketMessage
    {
        Gate::forUser($agent)->authorize('answer', $ticket);
        $body = $this->validated(['body' => $body], self::messageRules(), $attachment)['body'];

        return $this->withAttachment($attachment, function (Closure $stored) use ($ticket, $agent, $body) {
            $this->lockTicket($ticket);
            $this->ensureOpen($ticket);
            $message = $this->addMessage($ticket, $agent, $body, internal: false, fromRequester: false, attachment: $stored());

            if ($ticket->assigned_to === null) {
                $ticket->forceFill(['assigned_to' => $agent->getKey()])->save();
            }

            if ($ticket->status === TicketStatus::Received) {
                $ticket->transitionTo(TicketStatus::InProgress, $agent);
            }

            $ticket->logActivity('ticket.replied', ['by' => 'staff', 'attachment' => $message->hasAttachment()], $agent);
            TicketChanged::dispatch($ticket, TicketChanged::ANSWERED, $message, $agent);

            return $message;
        });
    }
}

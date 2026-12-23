<?php

namespace App\Actions\Ticket;

use App\Actions\Ticket\Concerns\HandlesTicket;
use App\Enums\TicketStatus;
use App\Events\TicketChanged;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Support\Ticket\TicketSpamGuard;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

/**
 * Réponse du demandeur : chargeur (`handle`, pièce jointe facultative) ou invité par son lien signé (`asGuest`, sans
 * pièce jointe). Rouvre un ticket résolu (`resolved` → `in_progress`). Ticket clos : `ticket.closed`.
 */
class ReplyToTicket
{
    use HandlesTicket;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [...self::messageRules(), ...self::attachmentRules()];
    }

    public function handle(Ticket $ticket, User $user, ?string $body, ?UploadedFile $attachment = null): TicketMessage
    {
        Gate::forUser($user)->authorize('reply', $ticket);
        $body = $this->validated(['body' => $body], self::messageRules(), $attachment)['body'];

        return $this->withAttachment($attachment, function (Closure $stored) use ($ticket, $user, $body) {
            $this->lockTicket($ticket);
            Gate::forUser($user->fresh())->authorize('reply', $ticket);

            return $this->reply($ticket, $user, $body, $stored());
        });
    }

    /** L'appelant a vérifié la signature du lien (route `signed`). */
    public function asGuest(Ticket $ticket, ?string $body): TicketMessage
    {
        ($ticket->isGuest() ? Response::allow() : Response::denyAsNotFound())->authorize();
        $body = $this->validated(['body' => $body], self::messageRules())['body'];
        TicketSpamGuard::hitGuestReplyLimit($ticket);

        return $this->withAttachment(null, function () use ($ticket, $body) {
            $this->lockTicket($ticket);

            return $this->reply($ticket, null, $body);
        });
    }

    /** @param  array<string, mixed>  $attachment */
    private function reply(Ticket $ticket, ?User $user, string $body, array $attachment = []): TicketMessage
    {
        $this->ensureOpen($ticket);
        $message = $this->addMessage($ticket, $user, $body, internal: false, fromRequester: true, attachment: $attachment);

        if ($ticket->status === TicketStatus::Resolved) {
            $ticket->transitionTo(TicketStatus::InProgress, $user, attributes: ['resolved_at' => null]);
        }

        $ticket->logActivity('ticket.replied', ['by' => 'requester', 'attachment' => $message->hasAttachment()], $user);
        TicketChanged::dispatch($ticket, TicketChanged::REPLIED, $message);

        return $message;
    }
}

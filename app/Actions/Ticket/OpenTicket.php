<?php

namespace App\Actions\Ticket;

use App\Actions\Ticket\Concerns\HandlesTicket;
use App\Events\TicketChanged;
use App\Exceptions\ActionRefused;
use App\Models\Organization;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Ticket\TicketSpamGuard;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

/**
 * Ticket ouvert par un chargeur au nom d'une structure (la structure affichée : ActiveOrganization::expect()), quel que
 * soit son statut. Nom, e-mail et téléphone viennent du compte. Pièce jointe facultative.
 */
class OpenTicket
{
    use HandlesTicket;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [...self::ticketRules(), ...self::attachmentRules()];
    }

    /**
     * @param  array{service?: string|null, subject?: string, body?: string}  $data  `service` : slug d'un service publié
     *
     * @throws ActionRefused ticket.too_many (429)
     */
    public function handle(User $user, Organization $organization, array $data, ?UploadedFile $attachment = null): Ticket
    {
        Gate::forUser($user)->authorize('create', [Ticket::class, $organization]);
        $data = $this->validated($data, self::ticketRules(), $attachment);
        TicketSpamGuard::hitUserLimit($user);

        return $this->withAttachment($attachment, function (Closure $stored) use ($user, $organization, $data) {
            $ticket = (new Ticket)->forceFill([
                'organization_id' => $organization->getKey(),
                'user_id' => $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'locale' => $user->locale ?: app()->getLocale(),
                'service_id' => $this->serviceId($data['service'] ?? null),
                'subject' => $data['subject'],
                'body' => $data['body'],
                ...$stored(),
            ]);
            $ticket->save();

            $ticket->logActivity('ticket.opened', [
                'guest' => false,
                'service' => $data['service'] ?? null,
                'attachment' => $ticket->hasAttachment(),
            ], $user);
            TicketChanged::dispatch($ticket, TicketChanged::OPENED);

            return $ticket;
        });
    }
}

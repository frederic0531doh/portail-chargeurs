<?php

namespace App\Actions\Ticket;

use App\Actions\Ticket\Concerns\HandlesTicket;
use App\Events\TicketChanged;
use App\Exceptions\ActionRefused;
use App\Models\Ticket;
use App\Support\Ticket\TicketSpamGuard;
use Illuminate\Support\Facades\DB;

/**
 * Ticket ouvert sans compte, depuis `/aide` ou par l'API sans jeton : nom et e-mail obligatoires, sans pièce jointe.
 * Protection contre les envois abusifs (TicketSpamGuard) : champ piège et délai de saisie pour le formulaire web,
 * limites par adresse IP et par e-mail partout. Le suivi se fait par le lien signé reçu par e-mail (GuestTicketLink).
 */
class OpenGuestTicket
{
    use HandlesTicket;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            ...self::ticketRules(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data  champs de rules() ; pour le formulaire web, aussi TicketSpamGuard::HONEYPOT et
     *                                      TicketSpamGuard::FORM_TOKEN
     * @param  bool  $fromForm  formulaire web : piège et délai contrôlés (faux pour l'application mobile)
     *
     * @throws ActionRefused ticket.rejected (422), ticket.too_many (429)
     */
    public function handle(array $data, ?string $ip, bool $fromForm = true): Ticket
    {
        $validated = $this->validated($data, self::rules());

        if ($fromForm) {
            TicketSpamGuard::checkForm($data);
        }

        TicketSpamGuard::hitGuestLimits($validated['email'], $ip);

        return DB::transaction(function () use ($validated) {
            $ticket = (new Ticket)->forceFill([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'locale' => app()->getLocale(),
                'service_id' => $this->serviceId($validated['service'] ?? null),
                'subject' => $validated['subject'],
                'body' => $validated['body'],
            ]);
            $ticket->save();

            $ticket->logActivity('ticket.opened', ['guest' => true, 'service' => $validated['service'] ?? null, 'attachment' => false]);
            TicketChanged::dispatch($ticket, TicketChanged::OPENED);

            return $ticket;
        });
    }
}

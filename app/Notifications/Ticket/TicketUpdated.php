<?php

namespace App\Notifications\Ticket;

use App\Models\Ticket;
use App\Models\User;
use App\Services\Push\PushChannel;
use App\Services\Push\PushMessage;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Ticket d'un chargeur : accusé de réception, réponse visible de l'assistance (texte compris), prise en charge,
 * résolution, fermeture automatique. Jamais de note interne : `$answer` est le texte d'une réponse visible.
 */
class TicketUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  string  $change  constante de App\Events\TicketChanged */
    public function __construct(public readonly Ticket $ticket, public readonly string $change, public readonly ?string $answer = null)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['database', 'mail', PushChannel::class];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(TicketText::for($this->ticket, $this->change, 'title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(TicketText::for($this->ticket, $this->change, 'body'));

        if ($this->answer !== null) {
            $mail->line(__('notifications.ticket.answer_intro'))->line($this->answer);
        }

        return $mail->action(__('notifications.ticket.open'), PortailUrl::to('espace/assistance/'.$this->ticket->uuid, app()->getLocale()))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'ticket',
            'uuid' => $this->ticket->uuid,
            'event' => $this->event(),
            'reference' => $this->ticket->reference,
            'title' => TicketText::for($this->ticket, $this->change, 'title'),
            'body' => TicketText::excerpt($this->answer) ?? TicketText::for($this->ticket, $this->change, 'body'),
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(
            TicketText::for($this->ticket, $this->change, 'title'),
            TicketText::excerpt($this->answer) ?? TicketText::for($this->ticket, $this->change, 'body'),
            ['type' => 'ticket', 'uuid' => $this->ticket->uuid, 'event' => $this->event()],
        );
    }

    /** `event` du push (docs/portail/api.md) : la fermeture automatique s'annonce `closed`. */
    private function event(): string
    {
        return $this->change === 'auto_closed' ? 'closed' : $this->change;
    }
}

<?php

namespace App\Notifications\Ticket;

use App\Models\Ticket;
use App\Support\Ticket\GuestTicketLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Même étape, par e-mail seul (Notification::route()) : invité, ou chargeur dont le compte n'est plus actif. Pour un
 * invité, chaque e-mail porte un nouveau lien signé de suivi (GuestTicketLink). Jamais de note interne.
 */
class TicketRequesterMail extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  string  $change  constante de App\Events\TicketChanged */
    public function __construct(public readonly Ticket $ticket, public readonly string $change, public readonly ?string $answer = null)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(TicketText::for($this->ticket, $this->change, 'title'))
            ->greeting(__('notifications.greeting', ['name' => $this->ticket->name]))
            ->line(TicketText::for($this->ticket, $this->change, 'body'));

        if ($this->answer !== null) {
            $mail->line(__('notifications.ticket.answer_intro'))->line($this->answer);
        }

        $link = GuestTicketLink::url($this->ticket);

        if ($link !== null) {
            $mail->action(__('notifications.ticket.follow'), $link)
                ->line(__('notifications.ticket.link_validity', ['days' => config('portail.tickets.guest_link_days')]));
        }

        return $mail->salutation(__('notifications.salutation'));
    }
}

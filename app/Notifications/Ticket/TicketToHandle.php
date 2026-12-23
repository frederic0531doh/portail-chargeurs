<?php

namespace App\Notifications\Ticket;

use App\Models\Ticket;
use App\Models\User;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Route;

/** Ticket ouvert, réponse du demandeur, ticket confié : agents de l'assistance (base et e-mail), sans le texte du message. */
class TicketToHandle extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  string  $change  `opened`, `replied` ou `assigned` (App\Events\TicketChanged) */
    public function __construct(public readonly Ticket $ticket, public readonly string $change)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        // Fiche du ticket (portail-admin, `admin.tickets.show`) ; l'administration est en français, sans préfixe de langue.
        $path = Route::has('admin.tickets.show') ? 'admin/tickets/'.$this->ticket->uuid : 'admin';

        return (new MailMessage)
            ->subject($this->text('title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->text('body'))
            ->action(__('notifications.ticket.open_admin'), PortailUrl::to($path, 'fr'))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'ticket',
            'uuid' => $this->ticket->uuid,
            'event' => 'staff_'.$this->change,
            'reference' => $this->ticket->reference,
            'title' => $this->text('title'),
            'body' => $this->text('body'),
        ];
    }

    private function text(string $part): string
    {
        return TicketText::for($this->ticket, 'staff_'.$this->change, $part);
    }
}

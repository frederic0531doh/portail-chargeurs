<?php

namespace App\Notifications\Seminar;

use App\Models\SeminarRegistration;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Même étape, par e-mail au participant quand il n'est pas la personne qui l'a inscrit (Notification::route()). Le
 * participant n'a pas forcément de compte : aucun lien vers l'espace chargeur.
 */
class SeminarParticipantMessage extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  string  $change  constante de App\Events\SeminarRegistrationChanged */
    public function __construct(
        public readonly SeminarRegistration $registration,
        public readonly string $change,
        public readonly ?string $reason = null,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(SeminarText::for($this->registration, $this->change, 'title'))
            ->greeting(__('notifications.greeting', ['name' => $this->registration->participant_name]))
            ->line(SeminarText::for($this->registration, $this->change, 'participant'))
            ->lineIf($this->reason !== null, __('notifications.reason', ['reason' => $this->reason]))
            ->salutation(__('notifications.salutation'));
    }
}

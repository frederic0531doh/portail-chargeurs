<?php

namespace App\Notifications\Seminar;

use App\Models\SeminarRegistration;
use App\Models\User;
use App\Services\Push\PushChannel;
use App\Services\Push\PushMessage;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Inscription enregistrée, confirmée, annulée, refusée (avec le motif), session annulée (avec le motif), rappel de la
 * veille, attestation disponible : personne qui a inscrit (ou titulaires et gestionnaires).
 */
class SeminarRegistrationUpdated extends Notification implements ShouldQueue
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
    public function via(User $notifiable): array
    {
        return ['database', 'mail', PushChannel::class];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->text('title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->text('body'))
            ->lineIf($this->reason !== null, __('notifications.reason', ['reason' => $this->reason]))
            ->action(__('notifications.seminar.open'), PortailUrl::to('espace/carte', app()->getLocale()).'#seminaires')
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'seminar',
            'uuid' => $this->registration->uuid,
            'event' => $this->change,
            'reference' => $this->registration->reference,
            'title' => $this->text('title'),
            'body' => $this->text('body'),
            'reason' => $this->reason,
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage($this->text('title'), $this->text('body'), ['type' => 'seminar', 'uuid' => $this->registration->uuid, 'event' => $this->change]);
    }

    private function text(string $part): string
    {
        return SeminarText::for($this->registration, $this->change, $part);
    }
}

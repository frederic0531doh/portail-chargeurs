<?php

namespace App\Notifications\Convoy;

use App\Models\Convoy;
use App\Models\User;
use App\Services\Push\PushChannel;
use App\Services\Push\PushMessage;
use App\Support\MailText;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Départ, point de passage, arrêt prolongé, sortie de corridor ou arrivée d'un convoi. Le texte cite la référence et,
 * s'il y a lieu, le nom du point de passage (défini par l'OIC) ; jamais d'immatriculation. Point de passage : base et
 * push seulement, pour ne pas envoyer un e-mail par ville traversée.
 */
class ConvoyUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public const EVENTS = ['departed', 'checkpoint_passed', 'long_stop', 'geofence_exit', 'arrived'];

    public function __construct(
        public readonly Convoy $convoy,
        public readonly string $event,
        public readonly ?string $checkpoint = null,
        public readonly ?int $minutes = null,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return $this->event === 'checkpoint_passed' ? ['database', PushChannel::class] : ['database', 'mail', PushChannel::class];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->text('title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->text('body'))
            ->action(__('notifications.convoy.open'), PortailUrl::to('espace/convois/'.$this->convoy->uuid, app()->getLocale()))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|int|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'convoy',
            'uuid' => $this->convoy->uuid,
            'reference' => $this->convoy->reference,
            'event' => $this->event,
            'title' => $this->text('title'),
            'body' => $this->text('body'),
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage($this->text('title'), $this->text('body'), ['type' => 'convoy', 'uuid' => $this->convoy->uuid, 'event' => $this->event]);
    }

    private function text(string $part): string
    {
        $key = $this->event === 'long_stop' && $this->checkpoint !== null ? 'long_stop_at' : $this->event;

        return __("notifications.convoy.{$key}.{$part}", [
            'reference' => $this->convoy->reference,
            'checkpoint' => $this->checkpoint === null ? '' : MailText::plain($this->checkpoint),
            'minutes' => (string) $this->minutes,
        ]);
    }
}

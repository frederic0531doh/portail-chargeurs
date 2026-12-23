<?php

namespace App\Notifications\ShipperCard;

use App\Models\ShipperCard;
use App\Models\User;
use App\Services\Push\PushChannel;
use App\Services\Push\PushMessage;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Rappel de renouvellement J-60, J-30 ou J-7 : titulaires actifs de la structure. */
class ShipperCardRenewalDue extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  int  $threshold  seuil atteint (60, 30 ou 7)
     * @param  int  $daysLeft  jours restants le jour de l'envoi
     */
    public function __construct(public readonly ShipperCard $card, public readonly int $threshold, public readonly int $daysLeft)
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
        return (new MailMessage)
            ->subject($this->text('title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->text('body'))
            ->action(__('notifications.shipper_card.renew'), PortailUrl::to('espace/carte', app()->getLocale()))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|int|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'shipper_card',
            'uuid' => $this->card->uuid,
            'event' => 'reminder',
            'days' => $this->threshold,
            'number' => $this->card->number,
            'title' => $this->text('title'),
            'body' => $this->text('body'),
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage($this->text('title'), $this->text('body'), [
            'type' => 'shipper_card', 'uuid' => $this->card->uuid, 'event' => 'reminder', 'days' => (string) $this->threshold,
        ]);
    }

    private function text(string $part): string
    {
        return trans_choice("notifications.shipper_card.reminder.{$part}", max(0, $this->daysLeft), [
            'number' => $this->card->number,
            'date' => $this->card->expires_at?->clone()->tz(config('portail.timezone'))->format('d/m/Y'),
        ]);
    }
}

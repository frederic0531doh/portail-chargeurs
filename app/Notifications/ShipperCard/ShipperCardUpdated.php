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

/**
 * Carte émise, renouvelée, suspendue (avec le motif), réactivée ou expirée, demande refusée ou renouvellement clos
 * (avec le motif) : titulaires et gestionnaires.
 */
class ShipperCardUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $change  constante de App\Events\ShipperCardChanged
     * @param  bool  $requestClosed  la suspension a clos un renouvellement demandé
     */
    public function __construct(
        public readonly ShipperCard $card,
        public readonly string $change,
        public readonly ?string $reason = null,
        public readonly bool $requestClosed = false,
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
            ->lineIf($this->requestClosed, __('notifications.shipper_card.renewal_closed_by_suspension'))
            ->action(__('notifications.shipper_card.open'), PortailUrl::to('espace/carte', app()->getLocale()))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'shipper_card',
            'uuid' => $this->card->uuid,
            'event' => $this->change,
            'number' => $this->card->number,
            'title' => $this->text('title'),
            'body' => $this->requestClosed ? $this->text('body').' '.__('notifications.shipper_card.renewal_closed_by_suspension') : $this->text('body'),
            'reason' => $this->reason,
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage($this->text('title'), $this->text('body'), ['type' => 'shipper_card', 'uuid' => $this->card->uuid, 'event' => $this->change]);
    }

    private function text(string $part): string
    {
        return __("notifications.shipper_card.{$this->change}.{$part}", [
            'number' => $this->card->number,
            'date' => $this->card->expires_at?->clone()->tz(config('portail.timezone'))->format('d/m/Y'),
        ]);
    }
}

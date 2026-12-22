<?php

namespace App\Notifications\Freight;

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
 * Bourse de Fret : nouvelle proposition, proposition acceptée ou refusée, offre expirée ou retirée par l'OIC, camions
 * retirés par l'OIC. Le texte cite la référence de l'offre (ou le trajet des camions) ; jamais de prix ni de coordonnée.
 */
class FreightUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public const EVENTS = ['proposal_received', 'proposal_accepted', 'proposal_rejected', 'offer_expired', 'offer_moderated', 'capacity_moderated'];

    /**
     * @param  string  $uuid  offre ; camions pour `capacity_moderated`
     * @param  string  $subject  référence de l'offre, ou trajet des camions
     * @param  string|null  $reason  motif d'un retrait par l'OIC
     */
    public function __construct(
        public readonly string $event,
        public readonly string $uuid,
        public readonly string $subject,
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
            ->action(__('notifications.freight.open'), PortailUrl::to($this->path(), app()->getLocale()))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'freight',
            'uuid' => $this->uuid,
            'event' => $this->event,
            'reference' => $this->event === 'capacity_moderated' ? null : $this->subject,
            'title' => $this->text('title'),
            'body' => $this->text('body'),
            'reason' => $this->reason,
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage($this->text('title'), $this->text('body'), ['type' => 'freight', 'uuid' => $this->uuid, 'event' => $this->event]);
    }

    /** Fiche de l'offre ; publications de la structure pour des camions retirés (écrans de portail-web). */
    public function path(): string
    {
        return $this->event === 'capacity_moderated' ? 'espace/fret?onglet=publications' : 'espace/fret/offres/'.$this->uuid;
    }

    private function text(string $part): string
    {
        return __("notifications.freight.{$this->event}.{$part}", [
            'reference' => $this->subject,
            'route' => MailText::plain($this->subject),
        ]);
    }
}

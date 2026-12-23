<?php

namespace App\Notifications\ShipperCard;

use App\Models\ShipperCard;
use App\Models\User;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Route;

/** Carte à émettre ou à renouveler (demande sans paiement, ou paiement reçu) : agents des comptes. */
class ShipperCardToReview extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  bool  $renewal  renouvellement d'une carte déjà émise */
    public function __construct(public readonly ShipperCard $card, public readonly bool $renewal)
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
        // Fiche de la carte (portail-admin, `admin.cards.show`) ; l'administration est en français, sans préfixe de langue.
        $path = Route::has('admin.cards.show') ? 'admin/cartes/'.$this->card->uuid : 'admin';

        return (new MailMessage)
            ->subject($this->text('title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->text('body'))
            ->action(__('notifications.shipper_card.open_admin'), PortailUrl::to($path, 'fr'))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'shipper_card',
            'uuid' => $this->card->uuid,
            'event' => $this->renewal ? 'renewal_to_review' : 'to_review',
            'title' => $this->text('title'),
            'body' => $this->text('body'),
        ];
    }

    private function text(string $part): string
    {
        return __('notifications.shipper_card.'.($this->renewal ? 'renewal_to_review' : 'to_review').'.'.$part, [
            'name' => $this->card->organization->legal_name,
        ]);
    }
}

<?php

namespace App\Listeners;

use App\Enums\OrganizationRole;
use App\Events\ShipperCardChanged;
use App\Notifications\ShipperCard\ShipperCardUpdated;
use Illuminate\Support\Facades\Notification;

/**
 * Carte émise, renouvelée, suspendue, réactivée ou expirée, demande refusée, renouvellement clos : titulaires et
 * gestionnaires actifs de la structure.
 */
class NotifyShipperCardMembers
{
    private const CHANGES = [
        ShipperCardChanged::ISSUED, ShipperCardChanged::RENEWED, ShipperCardChanged::SUSPENDED,
        ShipperCardChanged::REACTIVATED, ShipperCardChanged::EXPIRED, ShipperCardChanged::REFUSED,
        ShipperCardChanged::RENEWAL_CLOSED,
    ];

    public function handle(ShipperCardChanged $event): void
    {
        if (! in_array($event->change, self::CHANGES, true)) {
            return;
        }

        $recipients = $event->card->organization->members()->where('is_active', true)->get()
            ->filter(fn ($member) => $member->membership->role !== OrganizationRole::Agent);

        Notification::send($recipients, new ShipperCardUpdated($event->card->withoutRelations(), $event->change, $event->reason, $event->requestClosed));
    }
}

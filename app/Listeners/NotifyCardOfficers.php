<?php

namespace App\Listeners;

use App\Enums\StaffRole;
use App\Enums\UserType;
use App\Events\ShipperCardChanged;
use App\Models\User;
use App\Notifications\ShipperCard\ShipperCardToReview;
use Illuminate\Support\Facades\Notification;

/**
 * Carte à émettre ou à renouveler : agents `account_officer` et `super_admin` actifs. Dès la demande si rien n'est à
 * payer, sinon quand le paiement est confirmé.
 */
class NotifyCardOfficers
{
    public function handle(ShipperCardChanged $event): void
    {
        $card = $event->card;
        $requested = in_array($event->change, [ShipperCardChanged::REQUESTED, ShipperCardChanged::RENEWAL_REQUESTED], true);

        if (! ($requested && $card->amountDue() === null) && $event->change !== ShipperCardChanged::PAID) {
            return;
        }

        $officers = User::query()
            ->where(['type' => UserType::Staff, 'is_active' => true])
            ->whereHas('staffRoles', fn ($query) => $query->whereIn('role', [StaffRole::AccountOfficer, StaffRole::SuperAdmin]))
            ->get();

        Notification::send($officers, new ShipperCardToReview($card->withoutRelations(), $card->isIssued()));
    }
}

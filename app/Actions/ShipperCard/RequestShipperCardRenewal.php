<?php

namespace App\Actions\ShipperCard;

use App\Actions\ShipperCard\Concerns\LocksShipperCard;
use App\Enums\ShipperCardStatus;
use App\Events\ShipperCardChanged;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\ShipperCard;
use App\Models\User;
use App\Support\ShipperCard\CardValidity;
use Illuminate\Support\Facades\DB;

/**
 * Demande de renouvellement (chargeur titulaire ou gestionnaire, structure vérifiée), depuis `active`, `expiring` ou
 * `expired`. Le statut ne change pas : l'OIC renouvelle ensuite, après le paiement si un tarif est connu.
 */
class RequestShipperCardRenewal
{
    use LocksShipperCard;

    public const FROM = [ShipperCardStatus::Active, ShipperCardStatus::Expiring, ShipperCardStatus::Expired];

    public function handle(ShipperCard $card, User $user): ShipperCard
    {
        return DB::transaction(function () use ($card, $user) {
            $this->lockAs($user, 'requestRenewal', $card);

            if (! in_array($card->status, self::FROM, true)) {
                throw new InvalidTransition($card, $card->status, ShipperCardStatus::Active);
            }

            if ($card->hasOpenRequest()) {
                throw ActionRefused::because('shipper_card.renewal_pending');
            }

            $card->forceFill(['requested_at' => now(), 'amount_xof' => CardValidity::fee(), 'refusal_reason' => null])->save();
            $card->logActivity('shipper_card.renewal_requested', ['amount_xof' => $card->amount_xof], $user);
            ShipperCardChanged::dispatch($card, ShipperCardChanged::RENEWAL_REQUESTED);

            return $card;
        });
    }
}

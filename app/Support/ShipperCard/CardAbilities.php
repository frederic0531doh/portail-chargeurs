<?php

namespace App\Support\ShipperCard;

use App\Actions\ShipperCard\RequestShipperCardRenewal;
use App\Models\Organization;
use App\Models\ShipperCard;
use App\Models\User;
use App\Support\Payment\PaymentRefunds;
use Illuminate\Support\Facades\Gate;

/**
 * Boutons proposés au chargeur : droit donné par la policy et état de la carte. Bloc `actions` de l'API, et écran du
 * portail. Chaque action refait ces contrôles.
 */
final class CardAbilities
{
    /** @return array{can_request_renewal: bool, can_pay: bool, can_download_pdf: bool} */
    public static function for(?User $user, ShipperCard $card): array
    {
        $gate = Gate::forUser($user);

        return [
            'can_request_renewal' => self::canRequestRenewal($user, $card),
            'can_pay' => $card->amountDue() !== null && ! $card->hasConfirmedPayment() && ! PaymentRefunds::blocks($card) && $gate->allows('pay', $card),
            'can_download_pdf' => $card->hasDocument() && $gate->allows('view', $card),
        ];
    }

    /** Première demande : structure sans carte, ou dont la demande a été refusée. */
    public static function canRequest(?User $user, Organization $organization, ?ShipperCard $card): bool
    {
        return ($card === null || $card->isRefused())
            && Gate::forUser($user)->allows('create', [ShipperCard::class, $organization]);
    }

    public static function canRequestRenewal(?User $user, ShipperCard $card): bool
    {
        return in_array($card->status, RequestShipperCardRenewal::FROM, true) && ! $card->hasOpenRequest()
            && Gate::forUser($user)->allows('requestRenewal', $card);
    }
}

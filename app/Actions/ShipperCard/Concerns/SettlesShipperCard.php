<?php

namespace App\Actions\ShipperCard\Concerns;

use App\Enums\ShipperCardStatus;
use App\Exceptions\ActionRefused;
use App\Models\ShipperCard;
use App\Models\User;
use App\Support\ShipperCard\CardValidity;
use Carbon\CarbonImmutable;

/** Règles communes à l'émission et au renouvellement. */
trait SettlesShipperCard
{
    /** Demande conclue : rappels remis à zéro, PDF à refaire. */
    private const CLOSED_REQUEST = ['requested_at' => null, 'reminder_days' => null, 'pdf_path' => null, 'suspension_reason' => null, 'refusal_reason' => null];

    /** Une demande payante en cours se conclut après son paiement. */
    private function ensurePaid(ShipperCard $card): void
    {
        if ($card->amountDue() !== null && ! $card->hasConfirmedPayment()) {
            throw ActionRefused::because('shipper_card.payment_required');
        }
    }

    private function expiry(ShipperCard $card, ?string $expiresOn): CarbonImmutable
    {
        return $expiresOn !== null ? ShipperCard::endOfDay($expiresOn) : CardValidity::proposed($card);
    }

    /** Une échéance proche fait passer la carte à `expiring` sans attendre la commande planifiée. */
    private function settle(ShipperCard $card, ?User $by): void
    {
        if ($card->status === ShipperCardStatus::Active && CardValidity::statusFor($card) === ShipperCardStatus::Expiring) {
            $card->transitionTo(ShipperCardStatus::Expiring, $by);
        }
    }
}

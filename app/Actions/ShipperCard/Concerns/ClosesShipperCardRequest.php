<?php

namespace App\Actions\ShipperCard\Concerns;

use App\Enums\PaymentStatus;
use App\Exceptions\ActionRefused;
use App\Models\Payment;
use App\Models\ShipperCard;
use App\Models\User;

/**
 * Demande close sans suite (refus, clôture d'un renouvellement, suspension). Une demande payée ne se clôt pas : aucun
 * remboursement n'est géré en ligne ([à fournir] par l'OIC). Les paiements en attente sont annulés ; un paiement annoncé
 * ensuite par le prestataire est refusé (`payment.not_due`) et signalé aux agents.
 */
trait ClosesShipperCardRequest
{
    /** Motif communiqué au chargeur. */
    public const REASON_RULES = ['reason' => ['required', 'string', 'max:500']];

    private function ensureUnpaid(ShipperCard $card): void
    {
        if ($card->hasConfirmedPayment()) {
            throw ActionRefused::because('payment.already_paid');
        }
    }

    /** Même ordre de verrouillage que les paiements : la carte (déjà verrouillée), puis ses paiements. */
    private function cancelPendingPayments(ShipperCard $card, User $by): void
    {
        $card->payments()->where('status', PaymentStatus::Pending)->lockForUpdate()->get()
            ->each(fn (Payment $payment) => $payment->transitionTo(PaymentStatus::Cancelled, $by));
    }
}

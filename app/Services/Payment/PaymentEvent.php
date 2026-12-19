<?php

namespace App\Services\Payment;

use App\Enums\PaymentStatus;

/** Résultat annoncé par le prestataire, signature déjà vérifiée. */
final readonly class PaymentEvent
{
    /** @param  PaymentStatus::Paid|PaymentStatus::Failed  $status */
    public function __construct(public string $providerReference, public PaymentStatus $status, public int $amountXof) {}
}

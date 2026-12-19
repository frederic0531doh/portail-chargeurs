<?php

namespace App\Services\Payment;

/** Page de paiement ouverte chez le prestataire. */
final readonly class Checkout
{
    public function __construct(public string $providerReference, public string $url) {}
}

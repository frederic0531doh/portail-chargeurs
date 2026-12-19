<?php

namespace App\Services\Payment;

use App\Models\Payment;
use Illuminate\Http\Request;

/** Prestataire de paiement [à fournir] par l'OIC : FakePaymentGateway seulement. */
interface PaymentGateway
{
    /** Nom enregistré dans `payments.provider` et utilisé dans l'adresse du webhook. */
    public function name(): string;

    /**
     * Ouvre une page de paiement pour `$payment->amount_xof`. Peut être rappelée pour le même paiement après une
     * coupure : `$payment->uuid` sert de référence marchande.
     */
    public function createCheckout(Payment $payment): Checkout;

    /**
     * Lit un webhook après avoir vérifié sa signature.
     *
     * @throws InvalidWebhookSignature
     */
    public function readWebhook(Request $request): PaymentEvent;
}

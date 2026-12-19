<?php

namespace App\Events;

use App\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Le prestataire annonce un paiement réussi que le portail n'applique pas. Émis dans la transaction qui l'inscrit au
 * journal, sans attendre son enregistrement : si le signalement échoue, l'inscription est annulée et le rejeu recommence.
 */
class PaymentToRegularize
{
    use Dispatchable;

    public function __construct(public readonly Payment $payment, public readonly int $amountXof) {}
}

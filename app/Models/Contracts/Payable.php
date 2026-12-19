<?php

namespace App\Models\Contracts;

use App\Models\Payment;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Dossier payable en ligne : BSC aujourd'hui ; carte, demande de terrain et séminaire ensuite. Le modèle a une
 * colonne `organization_id`, une policy `pay` et un type public dans App\Support\PayableTypes.
 */
interface Payable
{
    /** Montant dû maintenant, en francs CFA entiers, ou null si rien n'est à payer. Jamais fourni par le client. */
    public function amountDue(): ?int;

    /** Appelé une seule fois, dans la transaction qui confirme le paiement. */
    public function paymentConfirmed(Payment $payment): void;

    public function payments(): MorphMany;
}

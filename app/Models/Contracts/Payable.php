<?php

namespace App\Models\Contracts;

use App\Models\Payment;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Dossier payable en ligne : BSC, demande de terrain, carte du chargeur, inscription à un séminaire. Le modèle a une
 * colonne `organization_id`, une policy `pay` et un type public dans App\Support\PayableTypes.
 */
interface Payable
{
    /** Montant dû maintenant, en francs CFA entiers, ou null si rien n'est à payer. Jamais fourni par le client. */
    public function amountDue(): ?int;

    /**
     * Clé d'unicité du paiement confirmé (`payments.paid_key`) : le dossier, ou la demande en cours pour un dossier
     * payé plusieurs fois (carte du chargeur). Trait App\Models\Concerns\PaidOnce pour un dossier payé une fois.
     */
    public function paidKey(): string;

    /** Un paiement confirmé couvre déjà ce qui est dû maintenant. */
    public function hasConfirmedPayment(): bool;

    /** Appelé une seule fois, dans la transaction qui confirme le paiement. */
    public function paymentConfirmed(Payment $payment): void;

    public function payments(): MorphMany;
}

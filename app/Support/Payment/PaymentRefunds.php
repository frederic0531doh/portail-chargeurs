<?php

namespace App\Support\Payment;

use App\Enums\PaymentStatus;
use App\Models\Contracts\Payable;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Model;

/**
 * Un paiement remboursé garde sa `paid_key` : ce dossier (pour la carte, cette demande) ne se paie plus en ligne
 * (`payment.refunded`). Seule définition, pour StartPayment, RecordPaymentEvent et les boutons `can_pay`.
 */
final class PaymentRefunds
{
    public static function blocks(Model&Payable $payable): bool
    {
        $key = $payable->paidKey();

        if ($payable->relationLoaded('payments')) {
            return $payable->getRelation('payments')->contains(fn (Payment $payment) => $payment->status === PaymentStatus::Refunded && $payment->paid_key === $key);
        }

        return Payment::query()->where(['paid_key' => $key, 'status' => PaymentStatus::Refunded])->exists();
    }
}

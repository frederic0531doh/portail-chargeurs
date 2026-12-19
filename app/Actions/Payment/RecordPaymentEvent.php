<?php

namespace App\Actions\Payment;

use App\Enums\PaymentStatus;
use App\Events\PaymentConfirmed;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Exceptions\PortailException;
use App\Models\Contracts\Payable;
use App\Models\Payment;
use App\Services\Payment\PaymentEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Résultat signé du prestataire : pending → paid ou failed. Un même résultat rejoué n'a aucun effet. À `paid`, le dossier
 * avance dans la même transaction. Un résultat contradictoire est refusé et journalisé, pour que l'OIC le traite.
 */
class RecordPaymentEvent
{
    public function handle(string $provider, PaymentEvent $event): Payment
    {
        $payment = Payment::query()->where(['provider' => $provider, 'provider_reference' => $event->providerReference])->firstOrFail();

        try {
            return DB::transaction(fn () => $this->apply($payment, $event));
        } catch (PortailException $e) {
            $payment->logActivity('payment.refused', ['cause' => $e->errorCode, 'announced' => $event->status->value]);

            throw $e;
        }
    }

    private function apply(Payment $payment, PaymentEvent $event): Payment
    {
        // Même ordre de verrouillage que StartPayment : le dossier, puis le paiement.
        $payable = $this->lockPayable($payment);
        $payment = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());

        if ($payment->amount_xof !== $event->amountXof) {
            throw ActionRefused::because('payment.amount_mismatch', status: 422);
        }

        if ($payment->status === $event->status) {
            return $payment;
        }

        if ($event->status === PaymentStatus::Failed) {
            return $payment->transitionTo(PaymentStatus::Failed);
        }

        if (! $payment->status->canTransitionTo(PaymentStatus::Paid)) {
            throw new InvalidTransition($payment, $payment->status, PaymentStatus::Paid);
        }

        if ($payable->payments()->where('status', PaymentStatus::Paid)->exists()) {
            throw ActionRefused::because('payment.already_paid');
        }

        $payment->transitionTo(PaymentStatus::Paid, attributes: [
            'paid_at' => now(),
            'paid_key' => $payment->payable_type.':'.$payment->payable_id, // contrainte d'unicité en base
        ]);
        $payable->paymentConfirmed($payment);
        PaymentConfirmed::dispatch($payment);

        return $payment;
    }

    private function lockPayable(Payment $payment): Model&Payable
    {
        return $payment->payable()->lockForUpdate()->firstOrFail();
    }
}

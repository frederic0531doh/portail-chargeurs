<?php

namespace App\Actions\Payment;

use App\Enums\PaymentStatus;
use App\Events\PaymentConfirmed;
use App\Events\PaymentToRegularize;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Exceptions\PortailException;
use App\Models\ActivityLog;
use App\Models\Contracts\Payable;
use App\Models\Payment;
use App\Services\Payment\PaymentEvent;
use App\Support\Payment\PaymentRefunds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Résultat signé du prestataire : pending → paid ou failed. Un même résultat rejoué n'a aucun effet. À `paid`, le dossier
 * avance dans la même transaction. Un résultat contradictoire est refusé et journalisé ; s'il annonce de l'argent reçu,
 * les agents qui voient les paiements sont prévenus.
 */
class RecordPaymentEvent
{
    public function handle(string $provider, PaymentEvent $event): Payment
    {
        $payment = Payment::query()->where(['provider' => $provider, 'provider_reference' => $event->providerReference])->firstOrFail();

        try {
            return DB::transaction(fn () => $this->apply($payment, $event));
        } catch (PortailException $e) {
            $this->reportRefusal($payment, $event, $e->errorCode);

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

        // Déjà enregistré, même remboursé depuis ; ou échec d'un paiement que l'OIC a déjà annulé.
        if ($payment->status === $event->status
            || ($event->status === PaymentStatus::Paid && $payment->paid_at !== null)
            || ($event->status === PaymentStatus::Failed && $payment->status === PaymentStatus::Cancelled)) {
            return $payment;
        }

        if ($event->status === PaymentStatus::Failed) {
            return $payment->transitionTo(PaymentStatus::Failed);
        }

        if (! $payment->status->canTransitionTo(PaymentStatus::Paid)) {
            throw new InvalidTransition($payment, $payment->status, PaymentStatus::Paid);
        }

        if ($payable->hasConfirmedPayment()) {
            throw ActionRefused::because('payment.already_paid');
        }

        // Dossier remboursé par l'OIC : il ne se paie plus ; l'argent annoncé est à régulariser.
        if (PaymentRefunds::blocks($payable)) {
            throw ActionRefused::because('payment.refunded');
        }

        $due = $payable->amountDue();

        if ($due !== $payment->amount_xof) {
            throw $due === null ? ActionRefused::because('payment.not_due') : ActionRefused::because('payment.amount_mismatch', status: 422);
        }

        $payment->transitionTo(PaymentStatus::Paid, attributes: [
            'paid_at' => now(),
            'paid_key' => $payable->paidKey(), // contrainte d'unicité en base
        ]);
        $payable->paymentConfirmed($payment);
        PaymentConfirmed::dispatch($payment);

        return $payment;
    }

    /** Une seule inscription, donc un seul signalement, par résultat annoncé : le prestataire peut le renvoyer en boucle. */
    private function reportRefusal(Payment $payment, PaymentEvent $event, string $cause): void
    {
        DB::transaction(function () use ($payment, $event, $cause) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());
            $announced = ['announced' => $event->status->value, 'amount_xof' => $event->amountXof];

            $known = ActivityLog::query()->whereMorphedTo('subject', $payment)->where('action', 'payment.refused')->get()
                ->contains(fn (ActivityLog $log) => Arr::only($log->changes, array_keys($announced)) == $announced);

            if ($known) {
                return;
            }

            $payment->logActivity('payment.refused', ['cause' => $cause, ...$announced]);

            if ($event->status === PaymentStatus::Paid) {
                PaymentToRegularize::dispatch($payment, $event->amountXof);
            }
        });
    }

    private function lockPayable(Payment $payment): Model&Payable
    {
        return $payment->payable()->lockForUpdate()->firstOrFail();
    }
}

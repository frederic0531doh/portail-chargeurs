<?php

namespace App\Actions\Payment;

use App\Enums\PaymentStatus;
use App\Exceptions\ActionRefused;
use App\Exceptions\ConnectorUnavailable;
use App\Models\Contracts\Payable;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\PaymentGateway;
use App\Support\Payment\PaymentRefunds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Ouvre le paiement d'un dossier, quel que soit le module. Le montant est lu sur le dossier (`amountDue()`), jamais reçu.
 * Un paiement encore en attente est repris : `$payment->wasRecentlyCreated` distingue les deux cas.
 */
class StartPayment
{
    /** @param  string  $idempotencyKey  UUID ; sur le web, créé avec le formulaire */
    public function handle(Model&Payable $payable, User $user, string $idempotencyKey): Payment
    {
        Gate::forUser($user)->authorize('pay', $payable);
        $gateway = app(PaymentGateway::class);

        try {
            $payment = DB::transaction(fn () => $this->reserve($payable, $user, strtolower($idempotencyKey), $gateway->name()));
        } catch (UniqueConstraintViolationException) {
            throw ActionRefused::because('idempotency.key_reused', status: 422);
        }

        return $payment->checkout_url === null ? $this->openCheckout($payment, $gateway) : $payment;
    }

    private function reserve(Model&Payable $payable, User $user, string $key, string $provider): Payment
    {
        $payable = $payable->newQuery()->lockForUpdate()->findOrFail($payable->getKey());

        if ($payable->hasConfirmedPayment()) {
            throw ActionRefused::because('payment.already_paid');
        }

        if (PaymentRefunds::blocks($payable)) {
            throw ActionRefused::because('payment.refunded');
        }

        $amount = $payable->amountDue();

        if ($amount === null) {
            throw ActionRefused::because('payment.not_due');
        }

        $pending = $payable->payments()->where(['status' => PaymentStatus::Pending, 'provider' => $provider, 'amount_xof' => $amount])->latest('id')->first();

        if ($pending) {
            return $pending;
        }

        $payment = new Payment;
        $payment->forceFill([
            'organization_id' => $payable->getAttribute('organization_id'),
            'created_by' => $user->getKey(),
            'amount_xof' => $amount,
            'provider' => $provider,
            'idempotency_key' => $key,
        ]);
        $payment->payable()->associate($payable);
        $payment->save();
        $payment->logActivity('payment.created', ['amount_xof' => $amount], $user);

        return $payment;
    }

    /** Hors transaction : un appel externe ne garde pas le dossier verrouillé. Après une panne, l'essai suivant reprend ici. */
    private function openCheckout(Payment $payment, PaymentGateway $gateway): Payment
    {
        try {
            $checkout = $gateway->createCheckout($payment);
        } catch (Throwable $e) {
            report($e);

            throw ConnectorUnavailable::for('payment');
        }

        Payment::query()->whereKey($payment->getKey())->whereNull('checkout_url')
            ->update(['provider_reference' => $checkout->providerReference, 'checkout_url' => $checkout->url]);

        $created = $payment->wasRecentlyCreated;
        $payment->refresh();

        // Montant corrigé pendant l'ouverture : la page demande l'ancien. Sa référence reste enregistrée, pour
        // reconnaître un paiement qui arriverait quand même.
        if ($payment->status === PaymentStatus::Cancelled) {
            throw ActionRefused::because('payment.amount_changed');
        }

        $payment->wasRecentlyCreated = $created;

        return $payment;
    }
}

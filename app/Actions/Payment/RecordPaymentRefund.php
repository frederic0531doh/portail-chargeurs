<?php

namespace App\Actions\Payment;

use App\Enums\PaymentStatus;
use App\Events\PaymentRefunded;
use App\Exceptions\InvalidTransition;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Enregistre un remboursement fait **hors du portail** (virement, guichet) : `paid` → `refunded`, montant total, motif et
 * référence du virement. Aucun appel au prestataire ; procédure [à fournir], à confirmer par l'OIC.
 *
 * Le statut du dossier payé ne change pas et rien n'est rouvert : le dossier ne se paie plus en ligne (PaymentRefunds) et
 * les décisions refusées jusque-là pour `payment.already_paid` redeviennent possibles par leurs propres actions. La
 * personne qui a payé est prévenue. Motif dans l'historique et sur la ligne, jamais dans le journal.
 */
class RecordPaymentRefund
{
    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
            'transfer_reference' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @param  array{reason?: string, transfer_reference?: string}  $data
     *
     * @throws InvalidTransition payment.invalid_transition (paiement non confirmé ou déjà remboursé)
     */
    public function handle(Payment $payment, User $by, array $data): Payment
    {
        Gate::forUser($by)->authorize('refund', $payment);
        $data = array_map(fn ($value) => is_string($value) ? trim($value) : $value, Arr::only($data, array_keys(self::rules())));
        $data = Validator::make($data, self::rules())->validate();

        return DB::transaction(function () use ($payment, $by, $data) {
            // Même ordre de verrouillage que StartPayment et RecordPaymentEvent : le dossier, puis le paiement.
            $payment->payable()->lockForUpdate()->first();

            $payment->transitionTo(PaymentStatus::Refunded, $by, $data['reason'], [
                'refunded_at' => now(),
                'refunded_by' => $by->getKey(),
                'refund_reason' => $data['reason'],
                'refund_reference' => $data['transfer_reference'],
            ]);
            $payment->logActivity('payment.refund_recorded', ['amount_xof' => $payment->amount_xof], $by);
            PaymentRefunded::dispatch($payment);

            return $payment;
        });
    }
}

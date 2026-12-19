<?php

namespace App\Actions\Bsc;

use App\Actions\Bsc\Concerns\LocksBsc;
use App\Actions\Bsc\Concerns\MarksBscValidated;
use App\Enums\BscStatus;
use App\Enums\PaymentStatus;
use App\Events\BscStatusChanged;
use App\Models\BscRequest;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * awaiting_payment → validated, par un paiement confirmé (appelée par RecordPaymentEvent, jamais par un écran).
 * Le validateur reste l'agent qui a fixé les frais.
 */
class CompleteBscPayment
{
    use LocksBsc, MarksBscValidated;

    public function handle(BscRequest $bsc, Payment $payment): BscRequest
    {
        if ($payment->status !== PaymentStatus::Paid || ! $payment->payable()->is($bsc)) {
            throw new LogicException('Seul un paiement confirmé de ce dossier valide un BSC.');
        }

        return DB::transaction(function () use ($bsc) {
            $this->ensureFrom($this->lock($bsc), BscStatus::Validated, BscStatus::AwaitingPayment);
            $bsc->transitionTo(BscStatus::Validated, attributes: $this->validatedAttributes($bsc->fee_decided_by));
            BscStatusChanged::dispatch($bsc);

            return $bsc;
        });
    }
}

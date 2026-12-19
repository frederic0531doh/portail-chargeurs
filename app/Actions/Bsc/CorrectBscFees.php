<?php

namespace App\Actions\Bsc;

use App\Actions\Bsc\Concerns\LocksBsc;
use App\Actions\Bsc\Concerns\MarksBscValidated;
use App\Enums\BscFeeDecision;
use App\Enums\BscStatus;
use App\Enums\PaymentStatus;
use App\Events\BscFeeCorrected;
use App\Events\BscStatusChanged;
use App\Exceptions\ActionRefused;
use App\Models\BscRequest;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Corrige les frais d'un BSC qui attend son paiement : autre montant, ou « sans frais » (awaiting_payment → validated).
 * Les paiements en attente sont annulés : l'ancien montant ne peut plus valider le dossier.
 * Le motif va au journal seulement : jamais dans `status_histories`, que le chargeur lit.
 */
class CorrectBscFees
{
    use LocksBsc, MarksBscValidated;

    /**
     * Champs du formulaire de correction. `current_amount_xof` est le montant affiché à l'agent (champ caché) : la
     * correction est refusée si un collègue l'a changé entre-temps.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            ...ValidateBscRequest::rules(),
            'current_amount_xof' => ['present', 'nullable', 'integer'],
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }

    public function handle(BscRequest $bsc, User $agent, ?int $currentAmountXof, BscFeeDecision $decision, ?int $amountXof, string $reason): BscRequest
    {
        Gate::forUser($agent)->authorize('correctFees', $bsc);
        $reason = trim($reason);
        Validator::make([
            'fee_decision' => $decision->value,
            'amount_xof' => $amountXof,
            'current_amount_xof' => $currentAmountXof,
            'reason' => $reason,
        ], self::rules())->validate();

        return DB::transaction(function () use ($bsc, $agent, $currentAmountXof, $decision, $amountXof, $reason) {
            // Même ordre de verrouillage que les paiements : le dossier, puis ses paiements.
            $this->lock($bsc);
            $previous = $bsc->amount_xof === null ? null : (int) $bsc->amount_xof;
            $this->ensureCorrectable($bsc, $previous, $currentAmountXof);

            if ($decision === BscFeeDecision::Charged && $bsc->amountDue() === $amountXof) {
                throw ValidationException::withMessages(['amount_xof' => __('domain.bsc_fee_unchanged')]);
            }

            $bsc->payments()->where('status', PaymentStatus::Pending)->lockForUpdate()->get()
                ->each(fn (Payment $payment) => $payment->transitionTo(PaymentStatus::Cancelled, $agent));

            $fees = [
                'fee_decision' => $decision,
                'amount_xof' => $amountXof,
                'fee_decided_at' => now(),
                'fee_decided_by' => $agent->getKey(),
            ];

            if ($decision === BscFeeDecision::Waived) {
                $bsc->transitionTo(BscStatus::Validated, $agent, attributes: [...$fees, ...$this->validatedAttributes($agent->getKey())]);
                BscStatusChanged::dispatch($bsc);
            } else {
                $bsc->forceFill($fees)->save();
                BscFeeCorrected::dispatch($bsc, $amountXof);
            }

            $bsc->logActivity('bsc_request.fee_corrected', [
                'previous_amount_xof' => $previous,
                'fee_decision' => $decision->value,
                'amount_xof' => $amountXof,
                'reason' => $reason,
            ], $agent);

            return $bsc;
        });
    }

    private function ensureCorrectable(BscRequest $bsc, ?int $actual, ?int $shown): void
    {
        if ($bsc->status !== BscStatus::AwaitingPayment) {
            throw ActionRefused::because('bsc.fee_not_correctable', ['status' => $bsc->status->label()]);
        }

        if ($bsc->payments()->where('status', PaymentStatus::Paid)->exists()) {
            throw ActionRefused::because('payment.already_paid');
        }

        if ($actual !== $shown) {
            throw ActionRefused::because('bsc.fee_outdated');
        }
    }
}

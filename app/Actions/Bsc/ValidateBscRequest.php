<?php

namespace App\Actions\Bsc;

use App\Actions\Bsc\Concerns\LocksBsc;
use App\Actions\Bsc\Concerns\MarksBscValidated;
use App\Enums\BscFeeDecision;
use App\Enums\BscStatus;
use App\Enums\ReviewStatus;
use App\Events\BscStatusChanged;
use App\Exceptions\ActionRefused;
use App\Models\BscDocument;
use App\Models\BscRequest;
use App\Models\User;
use App\Support\Bsc\RequiredDocuments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * in_review → awaiting_payment avec un montant, ou in_review → validated « sans frais ». L'agent choisit toujours :
 * aucun montant n'est calculé ni proposé. La décision est inscrite au journal avec son auteur.
 */
class ValidateBscRequest
{
    use LocksBsc, MarksBscValidated;

    private const MAX_AMOUNT = 999_999_999_999;

    public function __construct(private RequiredDocuments $required) {}

    /**
     * Champs du formulaire de validation. Aucune valeur par défaut : l'écran ne coche rien à la place de l'agent.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'fee_decision' => ['required', Rule::enum(BscFeeDecision::class)],
            'amount_xof' => [
                'required_if:fee_decision,'.BscFeeDecision::Charged->value,
                'prohibited_if:fee_decision,'.BscFeeDecision::Waived->value,
                'nullable', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT,
            ],
        ];
    }

    public function handle(BscRequest $bsc, User $agent, BscFeeDecision $decision, ?int $amountXof = null): BscRequest
    {
        Gate::forUser($agent)->authorize('validate', $bsc);
        Validator::make(['fee_decision' => $decision->value, 'amount_xof' => $amountXof], self::rules())->validate();

        return DB::transaction(function () use ($bsc, $agent, $decision, $amountXof) {
            $to = $decision === BscFeeDecision::Charged ? BscStatus::AwaitingPayment : BscStatus::Validated;

            // awaiting_payment → validated existe aussi, mais par un paiement confirmé ou par CorrectBscFees.
            $this->ensureFrom($this->lock($bsc), $to, BscStatus::InReview);
            $this->ensureDocumentsReviewed($bsc);

            $attributes = [
                'fee_decision' => $decision,
                'amount_xof' => $amountXof,
                'fee_decided_at' => now(),
                'fee_decided_by' => $agent->getKey(),
                ...($to === BscStatus::Validated ? $this->validatedAttributes($agent->getKey()) : []),
            ];

            $bsc->transitionTo($to, $agent, attributes: $attributes);
            $bsc->logActivity('bsc_request.fee_decided', ['fee_decision' => $decision->value, 'amount_xof' => $amountXof], $agent);
            BscStatusChanged::dispatch($bsc);

            return $bsc;
        });
    }

    private function ensureDocumentsReviewed(BscRequest $bsc): void
    {
        $pending = $bsc->documents->contains(fn (BscDocument $document) => $document->status === ReviewStatus::Pending);

        if ($pending || $this->required->notAccepted($bsc) !== []) {
            throw ActionRefused::because('bsc.documents_not_reviewed');
        }
    }
}

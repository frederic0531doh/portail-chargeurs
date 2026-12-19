<?php

namespace App\Actions\Bsc;

use App\Actions\Bsc\Concerns\LocksBsc;
use App\Enums\BscStatus;
use App\Events\BscStatusChanged;
use App\Models\BscRequest;
use App\Models\User;
use App\Support\Bsc\BscFields;
use App\Support\Bsc\RequiredDocuments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;

/**
 * draft ou incomplete → submitted. Contrôle complet des valeurs enregistrées et des pièces exigées ; les erreurs
 * portent le nom du champ, ou `documents`.
 */
class SubmitBscRequest
{
    use LocksBsc;

    public function __construct(private RequiredDocuments $required) {}

    public function handle(BscRequest $bsc, User $user): BscRequest
    {
        Gate::forUser($user)->authorize('submit', $bsc);

        return DB::transaction(function () use ($bsc, $user) {
            $this->ensureFrom($this->lock($bsc), BscStatus::Submitted, BscStatus::Draft, BscStatus::Incomplete);

            Validator::make(BscFields::values($bsc), BscFields::submissionRules())
                ->after(function (ValidatorInstance $validator) use ($bsc) {
                    foreach ($this->required->missing($bsc) as $kind) {
                        $validator->errors()->add('documents', __('domain.bsc_document_missing', ['document' => $kind->label()]));
                    }
                })->validate();

            $bsc->transitionTo(BscStatus::Submitted, $user, attributes: [
                'submitted_at' => $bsc->submitted_at ?? now(), // ancienneté comptée depuis le premier envoi
                'complement_reason' => null,
            ]);
            BscStatusChanged::dispatch($bsc);

            return $bsc;
        });
    }
}

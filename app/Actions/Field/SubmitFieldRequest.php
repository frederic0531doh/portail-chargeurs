<?php

namespace App\Actions\Field;

use App\Actions\Field\Concerns\LocksField;
use App\Enums\FieldRequestStatus;
use App\Events\FieldRequestStatusChanged;
use App\Exceptions\InvalidTransition;
use App\Models\FieldRequest;
use App\Models\User;
use App\Support\Field\FieldRequestFields;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;

/**
 * draft → submitted (chargeur). Contrôle complet des valeurs enregistrées ; les erreurs portent le nom du champ
 * (`requested_for`, `details.<clé>`).
 */
class SubmitFieldRequest
{
    use LocksField;

    public function handle(FieldRequest $request, User $user): FieldRequest
    {
        return DB::transaction(function () use ($request, $user) {
            $this->lockAs($user, 'submit', $request);

            // Avant le contrôle des champs : une demande déjà envoyée donne 409, pas 422.
            if (! $request->status->canTransitionTo(FieldRequestStatus::Submitted)) {
                throw new InvalidTransition($request, $request->status, FieldRequestStatus::Submitted);
            }

            Validator::make(FieldRequestFields::values($request), FieldRequestFields::submissionRules($request->type))
                ->after(fn (ValidatorInstance $validator) => FieldRequestFields::checkSubmission($validator, $request))
                ->validate();

            $request->transitionTo(FieldRequestStatus::Submitted, $user, attributes: ['submitted_at' => $request->submitted_at ?? now()]);
            FieldRequestStatusChanged::dispatch($request);

            return $request;
        });
    }
}

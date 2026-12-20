<?php

namespace App\Actions\Dut;

use App\Actions\Dut\Concerns\LocksDut;
use App\Enums\DutStatus;
use App\Events\DutStatusChanged;
use App\Exceptions\InvalidTransition;
use App\Models\DutDocument;
use App\Models\User;
use App\Support\Dut\DutFields;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator as ValidatorInstance;

/**
 * draft → issued (chargeur). Contrôle complet des valeurs enregistrées ; les erreurs portent le nom du champ. Le PDF est
 * préparé ensuite, en file.
 */
class IssueDutDocument
{
    use LocksDut;

    public function handle(DutDocument $dut, User $user): DutDocument
    {
        return DB::transaction(function () use ($dut, $user) {
            $this->lockAs($user, 'issue', $dut);

            // Avant le contrôle des champs : un DUT déjà émis donne 409, pas 422.
            if (! $dut->status->canTransitionTo(DutStatus::Issued)) {
                throw new InvalidTransition($dut, $dut->status, DutStatus::Issued);
            }

            Validator::make(DutFields::values($dut), DutFields::issueRules())
                ->after(function (ValidatorInstance $validator) use ($dut) {
                    if ($dut->bsc_request_id !== null && ! DutFields::linkableBsc($dut->organization)->whereKey($dut->bsc_request_id)->exists()) {
                        $validator->errors()->add('bsc_uuid', __('domain.dut_bsc_invalid'));
                    }
                })->validate();

            $dut->transitionTo(DutStatus::Issued, $user, attributes: ['issued_at' => now(), 'qr_token' => Str::random(40)]);
            DutStatusChanged::dispatch($dut);

            return $dut;
        });
    }
}

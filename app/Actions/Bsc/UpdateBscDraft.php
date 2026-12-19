<?php

namespace App\Actions\Bsc;

use App\Actions\Bsc\Concerns\LocksBsc;
use App\Models\BscRequest;
use App\Models\User;
use App\Support\Bsc\BscFields;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Enregistre une étape du formulaire, ou quelques champs : brouillon et dossier à compléter. Seuls les champs présents
 * changent ; ceux que le chargeur ne remplit pas (frais, statut…) sont ignorés.
 */
class UpdateBscDraft
{
    use LocksBsc;

    /** @param  array<string, mixed>  $data */
    public function handle(BscRequest $bsc, User $user, array $data): BscRequest
    {
        Gate::forUser($user)->authorize('update', $bsc);

        return DB::transaction(function () use ($bsc, $user, $data) {
            $this->ensureEditable($this->lock($bsc));
            $bsc->fill(Validator::make(BscFields::normalize($data), BscFields::rules())->validate());
            $fields = array_keys($bsc->getDirty());

            if ($fields !== []) {
                $bsc->save();
                $bsc->logActivity('bsc_request.updated', ['fields' => $fields], $user);
            }

            return $bsc;
        });
    }
}

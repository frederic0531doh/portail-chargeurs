<?php

namespace App\Actions\Bsc;

use App\Actions\Bsc\Concerns\LocksBsc;
use App\Enums\BscStatus;
use App\Events\BscStatusChanged;
use App\Models\BscRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** draft ou incomplete → cancelled (chargeur). */
class CancelBscRequest
{
    use LocksBsc;

    public function handle(BscRequest $bsc, User $user): BscRequest
    {
        return DB::transaction(function () use ($bsc, $user) {
            Gate::forUser($user)->authorize('cancel', $this->lock($bsc)); // le droit dépend du statut : lu sous verrou
            $bsc->transitionTo(BscStatus::Cancelled, $user);
            BscStatusChanged::dispatch($bsc);

            return $bsc;
        });
    }
}

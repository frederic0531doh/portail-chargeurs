<?php

namespace App\Actions\Bsc;

use App\Actions\Bsc\Concerns\LocksBsc;
use App\Enums\BscStatus;
use App\Events\BscStatusChanged;
use App\Models\BscRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** in_review → rejected, motif obligatoire et communiqué au chargeur. */
class RejectBscRequest
{
    use LocksBsc;

    public function handle(BscRequest $bsc, User $agent, string $reason): BscRequest
    {
        Gate::forUser($agent)->authorize('reject', $bsc);
        $reason = $this->validReason($reason);

        return DB::transaction(function () use ($bsc, $agent, $reason) {
            $bsc->transitionTo(BscStatus::Rejected, $agent, $reason, ['rejection_reason' => $reason]);
            BscStatusChanged::dispatch($bsc, $reason);

            return $bsc;
        });
    }
}

<?php

namespace App\Actions\Bsc;

use App\Actions\Bsc\Concerns\LocksBsc;
use App\Enums\GuceStatus;
use App\Exceptions\ActionRefused;
use App\Jobs\Bsc\TransmitBscToGuceJob;
use App\Models\BscRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Un agent relance une transmission en échec, après l'épuisement des tentatives automatiques. */
class ResendBscToGuce
{
    use LocksBsc;

    public function handle(BscRequest $bsc, User $agent): BscRequest
    {
        Gate::forUser($agent)->authorize('retryDelivery', $bsc);

        DB::transaction(function () use ($bsc, $agent) {
            if ($this->lock($bsc)->guce_status !== GuceStatus::Failed) {
                throw ActionRefused::because('bsc.guce_not_failed');
            }

            $bsc->forceFill(['guce_status' => GuceStatus::Pending])->save();
            $bsc->logActivity('bsc_request.guce_resent', by: $agent);
        });

        TransmitBscToGuceJob::start($bsc);

        return $bsc->refresh();
    }
}

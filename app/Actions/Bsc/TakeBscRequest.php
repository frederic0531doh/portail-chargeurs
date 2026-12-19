<?php

namespace App\Actions\Bsc;

use App\Enums\BscStatus;
use App\Events\BscStatusChanged;
use App\Models\BscRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** submitted → in_review : l'agent qui prend en charge devient l'instructeur du dossier. */
class TakeBscRequest
{
    public function handle(BscRequest $bsc, User $agent): BscRequest
    {
        Gate::forUser($agent)->authorize('take', $bsc);

        return DB::transaction(function () use ($bsc, $agent) {
            $bsc->transitionTo(BscStatus::InReview, $agent, attributes: ['assigned_to' => $agent->getKey()]);
            BscStatusChanged::dispatch($bsc);

            return $bsc->unsetRelation('assignee');
        });
    }
}

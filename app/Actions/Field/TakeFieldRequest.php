<?php

namespace App\Actions\Field;

use App\Enums\FieldRequestStatus;
use App\Events\FieldRequestStatusChanged;
use App\Models\FieldRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** submitted → in_review : l'agent qui prend en charge devient l'instructeur de la demande. */
class TakeFieldRequest
{
    public function handle(FieldRequest $request, User $agent): FieldRequest
    {
        Gate::forUser($agent)->authorize('take', $request);

        return DB::transaction(function () use ($request, $agent) {
            $request->transitionTo(FieldRequestStatus::InReview, $agent, attributes: ['assigned_to' => $agent->getKey()]);
            FieldRequestStatusChanged::dispatch($request);

            return $request->unsetRelation('assignee');
        });
    }
}

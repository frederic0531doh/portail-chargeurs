<?php

namespace App\Actions\Field\Concerns;

use App\Enums\FieldRequestType;
use App\Models\EscortMission;
use App\Models\FieldRequest;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

trait LocksMission
{
    use ChecksConfirmedRequest, LocksField;

    /** Verrouille la demande, puis la mission ; droit `manageMission` sur une demande d'escorte confirmée. */
    private function lockMission(EscortMission $mission, User $agent): FieldRequest
    {
        $request = $mission->fieldRequest()->firstOrFail();
        $this->lock($request);
        Gate::forUser($agent->fresh())->authorize('manageMission', $request);
        $this->ensureConfirmed($request, FieldRequestType::Escort);
        $this->lock($mission);

        return $request;
    }
}

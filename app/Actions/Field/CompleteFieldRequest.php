<?php

namespace App\Actions\Field;

use App\Actions\Field\Concerns\LocksField;
use App\Enums\EscortMissionStatus;
use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Events\FieldRequestStatusChanged;
use App\Exceptions\ActionRefused;
use App\Models\FieldRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * confirmed → done. Refusé tant qu'un camion entré n'est pas sorti (parc), qu'un lot n'est pas sorti (entrepôt) ou que
 * la mission n'est pas terminée (escorte : FinishEscortMission réalise la demande).
 */
class CompleteFieldRequest
{
    use LocksField;

    public function handle(FieldRequest $request, User $agent): FieldRequest
    {
        Gate::forUser($agent)->authorize('complete', $request);

        return DB::transaction(function () use ($request, $agent) {
            $this->lock($request);

            if ($request->status === FieldRequestStatus::Confirmed) {
                $this->ensureFinished($request);
            }

            $request->transitionTo(FieldRequestStatus::Done, $agent);
            FieldRequestStatusChanged::dispatch($request);

            return $request;
        });
    }

    private function ensureFinished(FieldRequest $request): void
    {
        $code = match ($request->type) {
            FieldRequestType::Parking => $request->parkingStays()->whereNull('checked_out_at')->exists() ? 'field_request.trucks_inside' : null,
            FieldRequestType::BondedWarehouse => $request->warehouseLots()->whereNull('released_at')->exists() ? 'field_request.lots_in_stock' : null,
            FieldRequestType::Escort => $request->escortMission()->where('status', EscortMissionStatus::Done)->exists() ? null : 'field_request.mission_not_done',
            FieldRequestType::Transit => null,
        };

        if ($code !== null) {
            throw ActionRefused::because($code);
        }
    }
}

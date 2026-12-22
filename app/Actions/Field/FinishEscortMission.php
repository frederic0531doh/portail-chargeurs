<?php

namespace App\Actions\Field;

use App\Actions\Field\Concerns\LocksMission;
use App\Enums\EscortMissionStatus;
use App\Enums\FieldRequestStatus;
use App\Events\FieldRequestStatusChanged;
use App\Models\EscortMission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Mission in_progress → done, avec un rapport facultatif (lu par l'OIC seulement). La demande d'escorte est réalisée. */
class FinishEscortMission
{
    use LocksMission;

    public function handle(EscortMission $mission, User $agent, ?string $report = null): EscortMission
    {
        $report = trim((string) $report) ?: null;
        Validator::make(['report' => $report], ['report' => ['nullable', 'string', 'max:5000']])->validate();

        return DB::transaction(function () use ($mission, $agent, $report) {
            $request = $this->lockMission($mission, $agent);
            $mission->transitionTo(EscortMissionStatus::Done, $agent, attributes: ['report' => $report]);

            $request->transitionTo(FieldRequestStatus::Done, $agent);
            FieldRequestStatusChanged::dispatch($request);

            return $mission;
        });
    }
}

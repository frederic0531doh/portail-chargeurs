<?php

namespace App\Actions\Field;

use App\Actions\Field\Concerns\LocksMission;
use App\Enums\EscortMissionStatus;
use App\Models\EscortMission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Mission planned → in_progress : l'escorte est partie. */
class StartEscortMission
{
    use LocksMission;

    public function handle(EscortMission $mission, User $agent): EscortMission
    {
        return DB::transaction(function () use ($mission, $agent) {
            $this->lockMission($mission, $agent);

            return $mission->transitionTo(EscortMissionStatus::InProgress, $agent);
        });
    }
}

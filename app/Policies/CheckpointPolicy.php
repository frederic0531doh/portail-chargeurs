<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\Checkpoint;
use App\Models\User;

/** Points de contrôle et zones (geofencing), gérés par l'OIC. Lus par tout compte connecté. */
class CheckpointPolicy
{
    public function create(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::FleetSupervisor);
    }

    public function update(User $user, Checkpoint $checkpoint): bool
    {
        return $user->hasStaffRole(StaffRole::FleetSupervisor);
    }
}

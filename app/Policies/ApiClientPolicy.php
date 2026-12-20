<?php

namespace App\Policies;

use App\Enums\ApiClientKind;
use App\Enums\StaffRole;
use App\Models\ApiClient;
use App\Models\User;

/** Clients machine. Les clients de télématique relèvent du suivi des convois. */
class ApiClientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::FleetSupervisor);
    }

    public function create(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::FleetSupervisor);
    }

    public function deactivate(User $user, ApiClient $client): bool
    {
        return $client->kind === ApiClientKind::Telemetry && $user->hasStaffRole(StaffRole::FleetSupervisor);
    }
}

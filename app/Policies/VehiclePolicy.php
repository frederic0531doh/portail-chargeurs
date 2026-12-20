<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\User;
use App\Models\Vehicle;

/** Création par le chargeur : `manageFleet` sur la structure (OrganizationPolicy). */
class VehiclePolicy extends OrganizationOwnedPolicy
{
    protected function staffRoles(): array
    {
        return [StaffRole::FleetSupervisor];
    }

    /** Liste des agents : véhicules et boîtiers GPS. */
    public function viewAny(User $user): bool
    {
        return $user->hasStaffRole(...$this->staffRoles());
    }

    /** Attribuer ou retirer un boîtier GPS : l'OIC seulement, pour qu'un chargeur ne revendique pas celui d'un autre. */
    public function assignTracker(User $user, Vehicle $vehicle): bool
    {
        return $user->hasStaffRole(...$this->staffRoles());
    }
}

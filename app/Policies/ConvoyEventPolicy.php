<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\ConvoyEvent;
use App\Models\User;

/** Alertes des convois, traitées par l'OIC. */
class ConvoyEventPolicy
{
    /** Acquitter une alerte (arrêt prolongé, sortie de corridor). */
    public function acknowledge(User $user, ConvoyEvent $event): bool
    {
        return $user->hasStaffRole(StaffRole::FleetSupervisor);
    }
}

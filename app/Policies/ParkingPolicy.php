<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\Parking;
use App\Models\User;

/** Parcs de stationnement : liste publique ; gestion, entrées et sorties par les agents de terrain. */
class ParkingPolicy
{
    /** Créer ou modifier un parc (capacité, horaires, ouverture). */
    public function manage(User $user, ?Parking $parking = null): bool
    {
        return $user->hasStaffRole(StaffRole::FieldOfficer);
    }

    /** Enregistrer l'entrée d'un camion. */
    public function checkIn(User $user, Parking $parking): bool
    {
        return $user->hasStaffRole(StaffRole::FieldOfficer);
    }
}

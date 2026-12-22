<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\ParkingStay;
use App\Models\User;

class ParkingStayPolicy
{
    /** Enregistrer la sortie d'un camion. */
    public function checkOut(User $user, ParkingStay $stay): bool
    {
        return $user->hasStaffRole(StaffRole::FieldOfficer);
    }
}

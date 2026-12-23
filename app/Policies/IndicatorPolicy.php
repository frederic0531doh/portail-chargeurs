<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\Indicator;
use App\Models\User;

/**
 * Indicateurs de l'Observatoire : saisie et import par `editor` et `super_admin` actifs. La lecture publique des séries
 * (App\Support\Observatory\IndicatorSeries) ne passe pas par cette policy.
 */
class IndicatorPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    public function create(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    public function update(User $user, ?Indicator $indicator = null): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    public function delete(User $user, ?Indicator $indicator = null): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }

    /** Analyser un fichier CSV, puis enregistrer son aperçu. */
    public function import(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::Editor);
    }
}

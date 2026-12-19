<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Comptes des agents OIC, gérés par un super administrateur dont la double authentification est confirmée. */
class UserPolicy
{
    /** Envoyer un lien pour choisir un nouveau mot de passe. */
    public function sendPasswordReset(User $user, User $agent): Response
    {
        return $this->resetAccess($user, $agent);
    }

    /** Retirer la double authentification, activée ou en cours d'activation. */
    public function resetTwoFactor(User $user, User $agent): Response
    {
        $response = $this->resetAccess($user, $agent);

        return $response->allowed() && $agent->two_factor_secret === null
            ? Response::deny(__('domain.staff_two_factor_absent'))
            : $response;
    }

    private function resetAccess(User $user, User $agent): Response
    {
        return match (true) {
            ! $user->hasStaffRole(StaffRole::SuperAdmin) => Response::deny(),
            ! $user->hasEnabledTwoFactorAuthentication() => Response::deny(__('domain.staff_two_factor_needed')),
            ! $agent->isStaff() => Response::deny(__('domain.staff_account_only')),
            $user->is($agent) => Response::deny(__('domain.staff_own_account')),
            default => Response::allow(),
        };
    }
}

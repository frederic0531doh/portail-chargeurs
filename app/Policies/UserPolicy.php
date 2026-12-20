<?php

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Comptes des agents OIC, gérés par un super administrateur dont la double authentification est confirmée. */
class UserPolicy
{
    public function createStaff(User $user): Response
    {
        return match (true) {
            ! $user->hasStaffRole(StaffRole::SuperAdmin) => Response::deny(),
            ! $user->hasEnabledTwoFactorAuthentication() => Response::deny(__('domain.staff_two_factor_needed')),
            default => Response::allow(),
        };
    }

    /** Nom, téléphone et rôles, les siens compris. Se retirer `super_admin` est refusé par UpdateStaffMember. */
    public function updateStaff(User $user, User $agent): Response
    {
        $response = $this->createStaff($user);

        return $response->allowed() && ! $agent->isStaff() ? Response::deny(__('domain.staff_account_only')) : $response;
    }

    public function deactivate(User $user, User $agent): Response
    {
        $response = $this->updateStaff($user, $agent);

        return $response->denied() ? $response : match (true) {
            $user->is($agent) => Response::deny(__('domain.staff_own_deactivation')),
            ! $agent->is_active => Response::deny(__('domain.staff_already_disabled')),
            default => $response,
        };
    }

    public function reactivate(User $user, User $agent): Response
    {
        $response = $this->updateStaff($user, $agent);

        return $response->allowed() && $agent->is_active ? Response::deny(__('domain.staff_already_active')) : $response;
    }

    /** Renvoyer son premier lien à un agent qui n'a pas encore choisi son mot de passe. */
    public function sendActivationLink(User $user, User $agent): Response
    {
        $response = $this->updateStaff($user, $agent);

        return $response->denied() ? $response : match (true) {
            ! $agent->is_active => Response::deny(__('domain.staff_disabled')),
            ! $agent->isAwaitingActivation() => Response::deny(__('domain.staff_already_activated')),
            default => $response,
        };
    }

    /** Envoyer un lien pour choisir un nouveau mot de passe. */
    public function sendPasswordReset(User $user, User $agent): Response
    {
        $response = $this->resetAccess($user, $agent);

        return $response->denied() ? $response : match (true) {
            ! $agent->is_active => Response::deny(__('domain.staff_disabled')),
            $agent->isAwaitingActivation() => Response::deny(__('domain.staff_awaiting_activation')),
            default => $response,
        };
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
        $response = $this->updateStaff($user, $agent);

        return $response->allowed() && $user->is($agent) ? Response::deny(__('domain.staff_own_account')) : $response;
    }
}

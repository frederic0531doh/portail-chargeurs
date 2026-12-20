<?php

namespace App\Actions\Organization;

use App\Actions\Organization\Concerns\LocksOrganization;
use App\Enums\VerificationStatus;
use App\Events\OrganizationStatusChanged;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\Organization;
use App\Models\User;
use App\Support\Organization\VerificationBlocker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** pending → verified (agent OIC), une fois les pièces jointes contrôlées (VerificationBlocker). */
class VerifyOrganization
{
    use LocksOrganization;

    /**
     * @param  string|null  $fingerprint  Organization::controlledFingerprint() de la page lue par l'agent : la décision est
     *                                    refusée si une information contrôlée a changé depuis. À fournir par tout écran.
     */
    public function handle(Organization $organization, User $agent, ?string $fingerprint = null): Organization
    {
        Gate::forUser($agent)->authorize('review', $organization);

        return DB::transaction(function () use ($organization, $agent, $fingerprint) {
            $this->lock($organization);

            if ($organization->verification_status === VerificationStatus::Suspended) {
                // suspended → verified existe aussi, mais c'est une réactivation : ReactivateOrganization.
                throw new InvalidTransition($organization, VerificationStatus::Suspended, VerificationStatus::Verified);
            }

            if ($fingerprint !== null && ! hash_equals($organization->controlledFingerprint(), $fingerprint)) {
                throw ActionRefused::because('organization.outdated');
            }

            if ($organization->verification_status === VerificationStatus::Pending && $blocker = VerificationBlocker::for($organization)) {
                throw $blocker;
            }

            $organization->transitionTo(VerificationStatus::Verified, $agent, attributes: [
                'verified_at' => now(),
                'verified_by' => $agent->getKey(),
                'rejection_reason' => null,
            ]);

            OrganizationStatusChanged::dispatch($organization);

            return $organization;
        });
    }
}

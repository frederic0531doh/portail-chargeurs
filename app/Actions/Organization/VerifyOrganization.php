<?php

namespace App\Actions\Organization;

use App\Enums\VerificationStatus;
use App\Events\OrganizationStatusChanged;
use App\Exceptions\InvalidTransition;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** pending → verified (agent OIC). */
class VerifyOrganization
{
    public function handle(Organization $organization, User $agent): Organization
    {
        Gate::forUser($agent)->authorize('review', $organization);

        return DB::transaction(function () use ($organization, $agent) {
            if ($organization->verification_status === VerificationStatus::Suspended) {
                // suspended → verified existe aussi, mais c'est une réactivation : ReactivateOrganization.
                throw new InvalidTransition($organization, VerificationStatus::Suspended, VerificationStatus::Verified);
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

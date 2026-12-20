<?php

namespace App\Actions\Organization;

use App\Enums\VerificationStatus;
use App\Events\OrganizationStatusChanged;
use App\Exceptions\InvalidTransition;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** suspended → verified (agent OIC). */
class ReactivateOrganization
{
    public function handle(Organization $organization, User $agent): Organization
    {
        Gate::forUser($agent)->authorize('review', $organization);

        return DB::transaction(function () use ($organization, $agent) {
            $current = $organization->verification_status;

            if ($current !== VerificationStatus::Suspended) {
                throw new InvalidTransition($organization, $current, VerificationStatus::Verified);
            }

            $organization->transitionTo(VerificationStatus::Verified, $agent);
            OrganizationStatusChanged::dispatch($organization, reactivated: true);

            return $organization;
        });
    }
}

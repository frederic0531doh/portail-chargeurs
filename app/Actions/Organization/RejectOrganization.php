<?php

namespace App\Actions\Organization;

use App\Enums\VerificationStatus;
use App\Events\OrganizationStatusChanged;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** pending → rejected, motif obligatoire (agent OIC). */
class RejectOrganization
{
    /** @return array<string, array<int, string>> */
    public static function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:2000']];
    }

    public function handle(Organization $organization, User $agent, string $reason): Organization
    {
        Gate::forUser($agent)->authorize('review', $organization);

        return DB::transaction(function () use ($organization, $agent, $reason) {
            $organization->transitionTo(VerificationStatus::Rejected, $agent, $reason, ['rejection_reason' => $reason]);
            OrganizationStatusChanged::dispatch($organization, $reason);

            return $organization;
        });
    }
}

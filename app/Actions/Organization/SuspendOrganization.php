<?php

namespace App\Actions\Organization;

use App\Enums\VerificationStatus;
use App\Events\OrganizationStatusChanged;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** verified → suspended, motif obligatoire (agent OIC). Le motif est conservé dans `status_histories`. */
class SuspendOrganization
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
            $organization->transitionTo(VerificationStatus::Suspended, $agent, $reason);
            OrganizationStatusChanged::dispatch($organization, $reason);

            return $organization;
        });
    }
}

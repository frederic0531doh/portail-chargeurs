<?php

namespace App\Actions\Organization;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Change la structure active du compte, donc du portail et de l'application. Réservé à ses membres (404 sinon). */
class SwitchOrganization
{
    public function handle(User $user, Organization $organization): User
    {
        Gate::forUser($user->unsetRelation('organizations'))->authorize('activate', $organization);

        if (! $user->currentOrganization()->is($organization)) {
            DB::transaction(function () use ($user, $organization) {
                $user->forceFill(['current_organization_id' => $organization->getKey()])->save();
                $user->logActivity('account.organization_switched', ['organization' => $organization->uuid], $user);
            });
        }

        return $user;
    }
}

<?php

namespace App\Actions\Staff;

use App\Actions\Staff\Concerns\ResetsStaffAccess;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Rouvre le compte d'un agent : mot de passe, double authentification et rôles inchangés, sessions à rouvrir. */
class ReactivateStaffMember
{
    use ResetsStaffAccess;

    public function handle(User $agent, User $by, string $reason): void
    {
        Gate::forUser($by)->authorize('reactivate', $agent);
        $reason = $this->validReason($reason);

        DB::transaction(function () use ($agent, $by, $reason) {
            $this->lockAs($by, 'reactivate', $agent);

            $agent->forceFill(['is_active' => true])->save();
            $agent->logActivity('staff.reactivated', ['reason' => $reason], $by);
        });
    }
}

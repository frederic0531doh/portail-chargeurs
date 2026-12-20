<?php

namespace App\Actions\Staff;

use App\Actions\Account\RevokeAccess;
use App\Actions\Staff\Concerns\ResetsStaffAccess;
use App\Models\User;
use App\Notifications\Staff\StaffDeactivated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;

/**
 * Coupe aussitôt tous les accès d'un agent. Ses dossiers lui restent attribués, consultables et réattribuables
 * (App\Support\Staff\AssignedFiles en donne le nombre).
 */
class DeactivateStaffMember
{
    use ResetsStaffAccess;

    public function __construct(private RevokeAccess $revokeAccess) {}

    public function handle(User $agent, User $by, string $reason): void
    {
        Gate::forUser($by)->authorize('deactivate', $agent);
        $reason = $this->validReason($reason);

        DB::transaction(function () use ($agent, $by, $reason) {
            $this->lockAs($by, 'deactivate', $agent);

            $agent->forceFill(['is_active' => false])->save();
            Password::broker(config('fortify.passwords'))->deleteToken($agent);
            $this->revokeAccess->handle($agent);
            $agent->logActivity('staff.deactivated', ['reason' => $reason], $by);
            $agent->notify(new StaffDeactivated);
        });
    }
}

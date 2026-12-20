<?php

namespace App\Actions\Staff;

use App\Actions\Account\RevokeAccess;
use App\Actions\Staff\Concerns\ResetsStaffAccess;
use App\Models\User;
use App\Notifications\Staff\StaffTwoFactorReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

/**
 * Un super administrateur retire la double authentification d'un agent (téléphone et codes de secours perdus).
 * L'agent la réactive à la connexion suivante : EnsureTwoFactorConfirmed ne lui ouvre rien d'autre avant.
 */
class ResetStaffTwoFactor
{
    use ResetsStaffAccess;

    public function __construct(private RevokeAccess $revokeAccess, private DisableTwoFactorAuthentication $disable) {}

    public function handle(User $agent, User $by, string $reason): void
    {
        Gate::forUser($by)->authorize('resetTwoFactor', $agent);
        $this->reset($agent, $by, $reason);
    }

    public function handleFromServer(User $agent, string $reason): void
    {
        $this->ensureServerCommand($agent);
        $this->reset($agent, null, $reason);
    }

    private function reset(User $agent, ?User $by, string $reason): void
    {
        $reason = $this->validReason($reason);

        DB::transaction(function () use ($agent, $by, $reason) {
            $this->lockForReset($agent, $by, 'resetTwoFactor');
            ($this->disable)($agent);
            $this->revokeAccess->handle($agent);
            $agent->logActivity('staff.two_factor_reset', ['reason' => $reason], $by);
            $agent->notify(new StaffTwoFactorReset);
        });
    }
}

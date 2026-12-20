<?php

namespace App\Actions\Staff;

use App\Actions\Account\RevokeAccess;
use App\Actions\Staff\Concerns\ResetsStaffAccess;
use App\Models\User;
use App\Notifications\Staff\StaffPasswordResetLink;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;

/**
 * Un super administrateur envoie à un agent un lien pour choisir un nouveau mot de passe, sans jamais voir ce lien.
 * L'ancien mot de passe reste valable jusqu'à ce choix ; les sessions sont fermées aussitôt. Refusé si le compte est
 * désactivé ; un agent qui n'a jamais choisi de mot de passe reçoit plutôt SendStaffActivationLink.
 */
class SendStaffPasswordReset
{
    use ResetsStaffAccess;

    public function __construct(private RevokeAccess $revokeAccess) {}

    public function handle(User $agent, User $by, string $reason): void
    {
        Gate::forUser($by)->authorize('sendPasswordReset', $agent);
        $this->send($agent, $by, $reason);
    }

    public function handleFromServer(User $agent, string $reason): void
    {
        $this->ensureServerCommand($agent);
        $this->send($agent, null, $reason);
    }

    private function send(User $agent, ?User $by, string $reason): void
    {
        $reason = $this->validReason($reason);

        DB::transaction(function () use ($agent, $by, $reason) {
            $this->lockForReset($agent, $by, 'sendPasswordReset');

            if (! $agent->is_active) {
                throw new AuthorizationException(__('domain.staff_disabled')); // commande du serveur : sans policy
            }

            $token = Password::broker(config('fortify.passwords'))->createToken($agent); // remplace tout lien précédent
            $this->revokeAccess->handle($agent);
            $agent->logActivity('staff.password_reset_sent', ['reason' => $reason], $by);
            $agent->notify(new StaffPasswordResetLink($token));
        });
    }
}

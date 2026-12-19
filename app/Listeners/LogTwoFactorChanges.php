<?php

namespace App\Listeners;

use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;

/** Journal de la double authentification, pour tous les comptes. Aucun code ni aucune clé n'y est écrit. */
class LogTwoFactorChanges
{
    public function handle(TwoFactorAuthenticationConfirmed|RecoveryCodesGenerated|RecoveryCodeReplaced $event): void
    {
        $action = match ($event::class) {
            TwoFactorAuthenticationConfirmed::class => 'auth.two_factor_enabled',
            RecoveryCodesGenerated::class => 'auth.recovery_codes_regenerated',
            RecoveryCodeReplaced::class => 'auth.recovery_code_used',
        };

        $event->user->logActivity($action, by: $event->user);
    }
}

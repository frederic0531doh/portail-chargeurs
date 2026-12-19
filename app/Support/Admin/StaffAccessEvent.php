<?php

namespace App\Support\Admin;

/** Événements du journal (`activity_logs.action`) liés aux accès d'un agent, affichés sur sa fiche. */
enum StaffAccessEvent: string
{
    case PasswordResetSent = 'staff.password_reset_sent';
    case TwoFactorReset = 'staff.two_factor_reset';
    case TwoFactorEnabled = 'auth.two_factor_enabled';
    case RecoveryCodesRegenerated = 'auth.recovery_codes_regenerated';
    case RecoveryCodeUsed = 'auth.recovery_code_used';

    public function label(): string
    {
        return match ($this) {
            self::PasswordResetSent => 'Lien de nouveau mot de passe envoyé',
            self::TwoFactorReset => 'Double authentification réinitialisée',
            self::TwoFactorEnabled => 'Double authentification activée',
            self::RecoveryCodesRegenerated => 'Codes de secours renouvelés',
            self::RecoveryCodeUsed => 'Code de secours utilisé',
        };
    }
}

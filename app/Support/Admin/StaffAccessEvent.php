<?php

namespace App\Support\Admin;

use App\Enums\StaffRole;

/** Événements du journal (`activity_logs.action`) liés au compte d'un agent, affichés sur sa fiche. */
enum StaffAccessEvent: string
{
    case Created = 'staff.created';
    case ActivationLinkSent = 'staff.activation_link_sent';
    case Updated = 'staff.updated';
    case RolesChanged = 'staff.roles_changed';
    case Deactivated = 'staff.deactivated';
    case Reactivated = 'staff.reactivated';
    case PasswordResetSent = 'staff.password_reset_sent';
    case TwoFactorReset = 'staff.two_factor_reset';
    case TwoFactorEnabled = 'auth.two_factor_enabled';
    case RecoveryCodesRegenerated = 'auth.recovery_codes_regenerated';
    case RecoveryCodeUsed = 'auth.recovery_code_used';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Compte créé',
            self::ActivationLinkSent => 'Lien d’activation renvoyé',
            self::Updated => 'Informations modifiées',
            self::RolesChanged => 'Rôles modifiés',
            self::Deactivated => 'Compte désactivé',
            self::Reactivated => 'Compte réactivé',
            self::PasswordResetSent => 'Lien de nouveau mot de passe envoyé',
            self::TwoFactorReset => 'Double authentification réinitialisée',
            self::TwoFactorEnabled => 'Double authentification activée',
            self::RecoveryCodesRegenerated => 'Codes de secours renouvelés',
            self::RecoveryCodeUsed => 'Code de secours utilisé',
        };
    }

    /**
     * Détails lisibles de `changes`. Seules les valeurs attendues sont rendues : toute autre donnée du journal est tue.
     *
     * @param  array<string, mixed>|null  $changes
     * @return list<string>
     */
    public function details(?array $changes): array
    {
        $changes ??= [];
        $lines = match ($this) {
            self::Created => ['Rôles' => $this->roles($changes['roles'] ?? null)],
            self::RolesChanged => ['Rôles ajoutés' => $this->roles($changes['added'] ?? null), 'Rôles retirés' => $this->roles($changes['removed'] ?? null)],
            self::Updated => ['Champs modifiés' => implode(', ', array_intersect_key(
                ['name' => 'nom', 'phone' => 'téléphone'],
                array_flip(array_filter((array) ($changes['fields'] ?? null), is_string(...))),
            ))],
            default => [],
        };
        $lines['Motif'] = is_string($changes['reason'] ?? null) ? $changes['reason'] : '';
        $lines = array_filter($lines, fn (string $text) => $text !== '');

        return array_map(fn (string $label, string $text) => "{$label} : {$text}", array_keys($lines), $lines);
    }

    private function roles(mixed $values): string
    {
        return collect((array) $values)->map(fn (mixed $value) => is_string($value) ? StaffRole::tryFrom($value)?->label() : null)->filter()->join(', ');
    }
}

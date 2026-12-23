<?php

namespace App\Support\Admin;

use App\Models\SeminarSession;

/** État affiché d'une session (la table n'a pas de statut) : badge de <x-admin.status-badge>. */
enum SeminarSessionState: string
{
    case Draft = 'brouillon';
    case Published = 'publiee';
    case InProgress = 'en-cours';
    case Finished = 'terminee';
    case Cancelled = 'annulee';

    public static function of(SeminarSession $session): self
    {
        $finished = $session->ends_at !== null ? $session->ends_at->isPast() : ($session->starts_at?->lt(now()->subDay()) ?? false);

        return match (true) {
            $session->isCancelled() => self::Cancelled,
            $finished => self::Finished,
            $session->hasStarted() => self::InProgress,
            $session->is_published => self::Published,
            default => self::Draft,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Non publiée',
            self::Published => 'Publiée',
            self::InProgress => 'En cours',
            self::Finished => 'Terminée',
            self::Cancelled => 'Annulée',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Published => 'ok',
            self::InProgress => 'info',
            self::Cancelled => 'error',
            self::Draft, self::Finished => 'neutral',
        };
    }
}

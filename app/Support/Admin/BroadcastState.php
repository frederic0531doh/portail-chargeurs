<?php

namespace App\Support\Admin;

use App\Enums\NoticePushTarget;
use App\Models\NotificationBroadcast;

/** État d'un envoi ciblé dans l'historique : en cours tant que la file n'a pas fini (`completed_at`). */
enum BroadcastState: string
{
    case Sending = 'en-cours';
    case Completed = 'termine';

    public static function of(NotificationBroadcast $broadcast): self
    {
        return $broadcast->completed_at === null ? self::Sending : self::Completed;
    }

    public function label(): string
    {
        return match ($this) {
            self::Sending => 'En cours d’envoi',
            self::Completed => 'Terminé',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Sending => 'info',
            self::Completed => 'ok',
        };
    }

    /** Cible lisible : tous les chargeurs, un profil, ou une structure (charger `targetOrganization`). */
    public static function target(NotificationBroadcast $broadcast): string
    {
        return match ($broadcast->target) {
            NoticePushTarget::Profile => $broadcast->target->label().' : '.($broadcast->target_profile?->label() ?? '—'),
            NoticePushTarget::Organization => $broadcast->target->label().' : '.($broadcast->targetOrganization?->legal_name ?? 'structure supprimée'),
            default => $broadcast->target?->label() ?? '—',
        };
    }
}

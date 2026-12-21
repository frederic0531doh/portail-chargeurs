<?php

namespace App\Support\Admin;

/**
 * Événements du journal (`activity_logs.action`) affichés sur la fiche d'un convoi. Les changements de statut viennent
 * de `status_histories`, les événements du suivi de `convoy_events`.
 */
enum ConvoyActivity: string
{
    case Created = 'convoy.created';
    case Shared = 'convoy.shared';
    case AlertAcknowledged = 'convoy_event.acknowledged';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Convoi créé',
            self::Shared => 'Lien de suivi temporaire créé',
            self::AlertAcknowledged => 'Alerte acquittée',
        };
    }
}

<?php

namespace App\Support\Admin;

/** Événements du journal (`activity_logs.action`) d'un avis, affichés sur sa fiche. Le journal ne contient aucun texte d'avis. */
enum NoticeEvent: string
{
    case Created = 'notice.created';
    case Updated = 'notice.updated';
    case Published = 'notice.published';
    case Unpublished = 'notice.unpublished';
    case PushSent = 'notice.push_sent';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Avis créé',
            self::Updated => 'Avis modifié',
            self::Published => 'Avis publié',
            self::Unpublished => 'Avis retiré de la publication',
            self::PushSent => 'Envoyé en notification push',
        };
    }
}

<?php

namespace App\Support\Admin;

/** Événements du journal (`activity_logs.action`) d'un document, affichés sur sa fiche. Ni titre ni nom de fichier au journal. */
enum DocumentEvent: string
{
    case Created = 'document.created';
    case Updated = 'document.updated';
    case FileReplaced = 'document.file_replaced';
    case Published = 'document.published';
    case Unpublished = 'document.unpublished';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Document déposé',
            self::Updated => 'Document modifié',
            self::FileReplaced => 'Fichier remplacé',
            self::Published => 'Document publié',
            self::Unpublished => 'Document retiré de la publication',
        };
    }
}

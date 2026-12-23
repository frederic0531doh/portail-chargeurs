<?php

namespace App\Support\Admin;

use App\Models\Document;
use App\Rules\PublicDocumentFile;

/** Lecture d'un document dans l'administration : format du fichier, formats acceptés, champs du journal. */
final class DocumentSheet
{
    /** @var array<string, string> type réel (PublicDocumentFile::TYPES) => format affiché */
    public const FORMATS = [
        'application/pdf' => 'PDF',
        'application/msword' => 'Word (.doc)',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'Word (.docx)',
        'application/vnd.ms-excel' => 'Excel (.xls)',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'Excel (.xlsx)',
    ];

    /** @var array<string, string> champ du formulaire (journal `document.updated`) => libellé */
    public const FIELDS = [
        'title_fr' => 'titre (français)',
        'title_en' => 'titre (anglais)',
        'kind' => 'type',
        'service_id' => 'fiche service',
    ];

    /** Format du fichier enregistré, d'après son type, sinon son extension (dépôt antérieur au module) ; null sans fichier. */
    public static function format(Document $document): ?string
    {
        if (blank($document->path)) {
            return null;
        }

        if (isset(self::FORMATS[(string) $document->mime_type])) {
            return self::FORMATS[$document->mime_type];
        }

        $extension = strtolower(pathinfo($document->path, PATHINFO_EXTENSION));

        foreach (PublicDocumentFile::TYPES as $type => $extensions) {
            if (in_array($extension, $extensions, true)) {
                return self::FORMATS[$type];
            }
        }

        return $extension === '' ? 'Inconnu' : strtoupper($extension);
    }

    /** Format d'une entrée du journal (`mime_type`). */
    public static function formatOfType(?string $type): string
    {
        return self::FORMATS[(string) $type] ?? 'inconnu';
    }

    /** Attribut `accept` du champ de fichier. */
    public static function accept(): string
    {
        return collect(PublicDocumentFile::TYPES)->flatten()->map(fn (string $extension) => '.'.$extension)->join(',');
    }

    /** Formats et taille acceptés, pour l'aide du champ de fichier. */
    public static function fileHint(): string
    {
        $moduleKilobytes = (int) config('portail.documents.max_kb');
        $hint = 'PDF, Word (.doc, .docx) ou Excel (.xls, .xlsx), sans macro, '.UploadLimit::label($moduleKilobytes * 1024).' au plus.';

        if (UploadLimit::serverIsStricter($moduleKilobytes)) {
            $hint .= ' Le serveur n’accepte actuellement que '.UploadLimit::label((int) UploadLimit::serverBytes())
                .' par envoi : au-delà, l’équipe technique doit relever sa limite.';
        }

        return $hint;
    }
}

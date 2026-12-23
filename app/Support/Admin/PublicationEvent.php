<?php

namespace App\Support\Admin;

use App\Enums\PublicationKind;

/** Événements du journal d'une publication de l'Observatoire (aucun texte ni nom de fichier n'y figure). */
enum PublicationEvent: string
{
    case Created = 'observatory_publication.created';
    case Updated = 'observatory_publication.updated';
    case FileReplaced = 'observatory_publication.file_replaced';
    case Published = 'observatory_publication.published';
    case Unpublished = 'observatory_publication.unpublished';
    case Restored = 'observatory_publication.restored';

    public const FIELDS = [
        'kind' => 'type', 'title_fr' => 'titre (français)', 'title_en' => 'titre (anglais)',
        'summary_fr' => 'résumé (français)', 'summary_en' => 'résumé (anglais)', 'published_at' => 'date de publication', 'is_public' => 'visibilité',
    ];

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Publication déposée',
            self::Updated => 'Publication modifiée',
            self::FileReplaced => 'Fichier remplacé',
            self::Published => 'Publication publiée',
            self::Unpublished => 'Publication retirée de la publication',
            self::Restored => 'Publication rétablie, non publiée',
        };
    }

    /**
     * @param  array<string, mixed>|null  $changes
     * @return list<string>
     */
    public function details(?array $changes): array
    {
        $changes ??= [];
        $visibility = fn ($public) => $public ? 'visible par les visiteurs' : 'réservée aux chargeurs';
        $kind = fn ($value) => PublicationKind::tryFrom((string) $value)?->label() ?? (string) $value;
        $size = fn ($file) => is_array($file) && isset($file['size']) ? ServiceSheet::size((int) $file['size']) : 'aucun fichier';

        return array_values(array_filter([
            $this === self::Created && isset($changes['kind']) ? $kind($changes['kind']).', '.$visibility($changes['is_public'] ?? false) : null,
            ! empty($changes['fields']) ? 'Champs modifiés : '.collect($changes['fields'])->map(fn ($field) => self::FIELDS[$field] ?? $field)->join(', ') : null,
            array_key_exists('kind', $changes['after'] ?? []) ? 'Type : '.$kind($changes['before']['kind'] ?? null).' → '.$kind($changes['after']['kind']) : null,
            array_key_exists('is_public', $changes['after'] ?? []) ? 'Visibilité : '.$visibility($changes['before']['is_public'] ?? false).' → '.$visibility($changes['after']['is_public']) : null,
            $this === self::Restored && ($changes['was_published'] ?? false) ? 'Elle était publiée avant son retrait' : null,
            $this === self::FileReplaced ? $size($changes['before'] ?? null).' → '.$size($changes['after'] ?? null) : null,
        ]));
    }
}

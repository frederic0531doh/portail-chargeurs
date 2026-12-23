<?php

namespace App\Support\Admin;

/** Événements du journal (`activity_logs.action`) d'une session de formation, affichés sur sa fiche. */
enum SeminarEvent: string
{
    case Created = 'seminar_session.created';
    case Updated = 'seminar_session.updated';
    case Published = 'seminar_session.published';
    case Unpublished = 'seminar_session.unpublished';
    case Cancelled = 'seminar_session.cancelled';
    case AttendanceRecorded = 'seminar_session.attendance_recorded';
    case Exported = 'seminar_session.exported';

    /** Noms des champs d'une session, pour le journal. */
    public const FIELDS = [
        'kind' => 'type', 'title_fr' => 'titre (français)', 'title_en' => 'titre (anglais)',
        'description_fr' => 'description (français)', 'description_en' => 'description (anglais)',
        'city' => 'ville', 'venue' => 'lieu', 'starts_at' => 'début', 'ends_at' => 'fin', 'capacity' => 'capacité', 'fee_xof' => 'tarif',
    ];

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Session créée',
            self::Updated => 'Session modifiée',
            self::Published => 'Session publiée au calendrier',
            self::Unpublished => 'Session retirée du calendrier',
            self::Cancelled => 'Session annulée',
            self::AttendanceRecorded => 'Présence enregistrée',
            self::Exported => 'Inscriptions exportées',
        };
    }

    /**
     * @param  array<string, mixed>|null  $changes
     * @return list<string>
     */
    public function details(?array $changes): array
    {
        $changes ??= [];

        return array_values(array_filter([
            ! empty($changes['fields']) ? 'Champs modifiés : '.collect($changes['fields'])->map(fn ($field) => self::FIELDS[$field] ?? $field)->join(', ') : null,
            $this === self::Cancelled && isset($changes['registrations']) ? 'Inscriptions annulées : '.$changes['registrations'] : null,
            $this === self::AttendanceRecorded && isset($changes['count']) ? 'Participants marqués présents : '.$changes['count'] : null,
            $this === self::Exported && isset($changes['rows']) ? 'Lignes exportées : '.$changes['rows'] : null,
        ]));
    }
}

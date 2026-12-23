<?php

namespace App\Support\Admin;

/** Événements du journal d'un ticket (jamais le texte d'un message ni les coordonnées du demandeur). */
enum TicketEvent: string
{
    case Opened = 'ticket.opened';
    case Replied = 'ticket.replied';
    case NoteAdded = 'ticket.note_added';
    case Taken = 'ticket.taken';
    case Assigned = 'ticket.assigned';
    case InProgress = 'ticket.in_progress';
    case Resolved = 'ticket.resolved';
    case Closed = 'ticket.closed';

    public function label(): string
    {
        return match ($this) {
            self::Opened => 'Ticket ouvert',
            self::Replied => 'Réponse',
            self::NoteAdded => 'Note interne ajoutée',
            self::Taken => 'Pris en charge',
            self::Assigned => 'Confié à un agent',
            self::InProgress => 'Passé « En cours »',
            self::Resolved => 'Marqué résolu',
            self::Closed => 'Clôturé',
        };
    }

    /**
     * @param  array<string, mixed>|null  $changes
     * @param  array<string, string>  $agents  uuid => nom des agents cités
     * @return list<string>
     */
    public function details(?array $changes, array $agents = []): array
    {
        $changes ??= [];

        return array_values(array_filter([
            $this === self::Opened ? (($changes['guest'] ?? false) ? 'Par un invité, sans compte' : 'Par un chargeur') : null,
            $this === self::Replied ? (($changes['by'] ?? null) === 'requester' ? 'Du demandeur' : 'De l’assistance OIC') : null,
            in_array($this, [self::Opened, self::Replied], true) && ($changes['attachment'] ?? false) ? 'Avec une pièce jointe' : null,
            $this === self::Assigned && is_string($changes['assignee'] ?? null) ? 'À '.($agents[$changes['assignee']] ?? 'un agent') : null,
        ]));
    }
}

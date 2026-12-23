<?php

namespace App\Notifications\Ticket;

use App\Models\Ticket;
use Illuminate\Support\Str;

/** Textes des notifications d'un ticket : lang/{fr,en}/notifications.php, `ticket.<étape>.<partie>`. */
final class TicketText
{
    /** Longueur d'une réponse reprise dans une notification push ou en base (l'e-mail la donne en entier). */
    public const EXCERPT_LENGTH = 180;

    public static function for(Ticket $ticket, string $change, string $part): string
    {
        return __("notifications.ticket.{$change}.{$part}", [
            'reference' => (string) $ticket->reference,
            'subject' => Str::limit((string) $ticket->subject, 80),
        ]);
    }

    public static function excerpt(?string $body): ?string
    {
        return $body === null ? null : Str::limit(Str::squish($body), self::EXCERPT_LENGTH);
    }
}

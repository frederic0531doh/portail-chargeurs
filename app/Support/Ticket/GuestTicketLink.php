<?php

namespace App\Support\Ticket;

use App\Models\Ticket;
use App\Support\PortailUrl;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Route;

/**
 * Lien signé de suivi d'un ticket invité, envoyé dans chaque e-mail : lecture du fil (sans les notes internes), réponse
 * et clôture. Valable `portail.tickets.guest_link_days` (30 jours), renouvelé à chaque e-mail. Route web créée par
 * `portail-web` : `GET /aide/tickets/{ticket}`, nom ROUTE, middleware `signed` (403 si expiré ou altéré).
 */
final class GuestTicketLink
{
    public const ROUTE = 'help.tickets.show';

    /** Adresse signée, ou null pour un ticket de chargeur (suivi dans l'espace) ou tant que la route n'existe pas. */
    public static function url(Ticket $ticket): ?string
    {
        if (! $ticket->isGuest() || ! Route::has(self::ROUTE)) {
            return null;
        }

        return PortailUrl::signedRoute(self::ROUTE, ['ticket' => $ticket->uuid], $ticket->locale ?? 'fr', self::expiresAt());
    }

    public static function expiresAt(): CarbonInterface
    {
        return now()->addDays(config('portail.tickets.guest_link_days'));
    }
}

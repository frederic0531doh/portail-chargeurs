<?php

namespace App\Support\Admin;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Onglets de la file de l'assistance (?statut=). « Mes tickets » : tickets reçus ou en cours confiés à l'agent ; ils
 * figurent aussi dans l'onglet de leur statut.
 */
enum TicketQueue: string
{
    case Received = 'recus';
    case InProgress = 'en-cours';
    case Mine = 'mes-tickets';
    case Resolved = 'resolus';
    case Closed = 'clotures';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Reçus',
            self::InProgress => 'En cours',
            self::Mine => 'Mes tickets',
            self::Resolved => 'Résolus',
            self::Closed => 'Clôturés',
        };
    }

    /** @param  Builder<Ticket>  $query */
    public function filter(Builder $query, User $agent): void
    {
        match ($this) {
            self::Received => $query->where('status', TicketStatus::Received),
            self::InProgress => $query->where('status', TicketStatus::InProgress),
            self::Mine => $query->open()->where('assigned_to', $agent->getKey()),
            self::Resolved => $query->where('status', TicketStatus::Resolved),
            self::Closed => $query->where('status', TicketStatus::Closed),
        };
    }

    /** Le ticket attend-il une réponse de l'OIC (ancienneté affichée, plus anciens en tête) ? */
    public function isOpen(): bool
    {
        return in_array($this, [self::Received, self::InProgress, self::Mine], true);
    }

    /** @return array{0: string, 1: string} colonne et sens du tri par défaut */
    public function defaultSort(): array
    {
        return $this->isOpen() ? ['created_at', 'asc'] : ['updated_at', 'desc'];
    }

    /** @return array<string, int> valeur => nombre de tickets */
    public static function counts(User $agent): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $tab) => [
            $tab->value => tap(Ticket::query(), fn (Builder $query) => $tab->filter($query, $agent))->count(),
        ])->all();
    }

    /** Ticket ouvert suivant (le plus ancien après celui-ci, sinon le plus ancien), ou null. */
    public static function after(Ticket $ticket): ?Ticket
    {
        $others = fn () => Ticket::query()->open()->whereKeyNot($ticket->getKey())->orderBy('created_at')->orderBy('id');

        return $others()->where('created_at', '>=', $ticket->created_at)->first() ?? $others()->first();
    }

    /**
     * Délai cible de première réponse, en heures, ou null tant que l'OIC ne l'a pas donné ([à fournir]) : l'ancienneté
     * ne se colore alors jamais.
     */
    public static function targetHours(): ?int
    {
        $hours = config('portail.tickets.response_target_hours');

        return is_numeric($hours) && (int) $hours > 0 ? (int) $hours : null;
    }
}

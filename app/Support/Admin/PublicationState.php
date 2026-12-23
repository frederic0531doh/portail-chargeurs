<?php

namespace App\Support\Admin;

use App\Models\ObservatoryPublication;
use Illuminate\Database\Eloquent\Builder;

/**
 * Publication de l'Observatoire : onglets de la liste (?statut=) et badge. « Programmée » : publiée, datée dans le futur.
 * « Retirée » : supprimée (`deleted_at`), rétablie non publiée par RestorePublication.
 */
enum PublicationState: string
{
    case Published = 'publiees';
    case Scheduled = 'programmees';
    case Unpublished = 'non-publiees';
    case Withdrawn = 'retirees';

    public static function of(ObservatoryPublication $publication): self
    {
        return match (true) {
            $publication->trashed() => self::Withdrawn,
            ! $publication->is_published => self::Unpublished,
            $publication->published_at?->isFuture() ?? false => self::Scheduled,
            default => self::Published,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Published => 'Publiée',
            self::Scheduled => 'Programmée',
            self::Unpublished => 'Non publiée',
            self::Withdrawn => 'Retirée',
        };
    }

    public function tabLabel(): string
    {
        return match ($this) {
            self::Published => 'Publiées',
            self::Scheduled => 'Programmées',
            self::Unpublished => 'Non publiées',
            self::Withdrawn => 'Retirées',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Published => 'ok',
            self::Scheduled => 'info',
            self::Unpublished, self::Withdrawn => 'neutral',
        };
    }

    /** @param  Builder<ObservatoryPublication>  $query */
    public function filter(Builder $query): void
    {
        match ($this) {
            self::Withdrawn => $query->onlyTrashed(),
            self::Unpublished => $query->where('is_published', false),
            self::Scheduled => $query->where('is_published', true)->where('published_at', '>', now()),
            self::Published => $query->where('is_published', true)->where(fn (Builder $query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now())),
        };
    }

    /** Nombre de l'onglet « Tous » : les publications en ligne ou non, sans les retirées. */
    public static function total(array $counts): int
    {
        return array_sum(array_diff_key($counts, [self::Withdrawn->value => true]));
    }

    /** @return array<string, int> */
    public static function counts(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $state) => [
            $state->value => tap(ObservatoryPublication::query(), fn (Builder $query) => $state->filter($query))->count(),
        ])->all();
    }
}

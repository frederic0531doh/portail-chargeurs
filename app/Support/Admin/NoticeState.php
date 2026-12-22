<?php

namespace App\Support\Admin;

use App\Models\Notice;
use Illuminate\Database\Eloquent\Builder;

/**
 * État d'un avis dans l'administration, affiché par <x-admin.status-badge> et filtré par onglet (?statut=). Un avis
 * dont la fin de validité est passée est échu, publié ou non (Notice::isExpired()) ; les autres états suivent la
 * portée Notice::current().
 */
enum NoticeState: string
{
    case Draft = 'brouillons';
    case Current = 'publies';
    case Upcoming = 'a-venir';
    case Expired = 'echus';

    public static function of(Notice $notice): self
    {
        return match (true) {
            $notice->isExpired() => self::Expired,
            ! $notice->is_published => self::Draft,
            $notice->starts_at !== null && $notice->starts_at->isFuture() => self::Upcoming,
            default => self::Current,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Current => 'Publié',
            self::Upcoming => 'À venir',
            self::Expired => 'Échu',
        };
    }

    /** Libellé de l'onglet de la liste. */
    public function tabLabel(): string
    {
        return match ($this) {
            self::Draft => 'Brouillons',
            self::Current => 'Publiés',
            self::Upcoming => 'À venir',
            self::Expired => 'Échus',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'neutral',
            self::Current => 'ok',
            self::Upcoming => 'info',
            self::Expired => 'wait',
        };
    }

    /** @param  Builder<Notice>  $query */
    public function filter(Builder $query): void
    {
        $now = now();
        $notExpired = fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now));

        match ($this) {
            self::Expired => $query->whereNotNull('ends_at')->where('ends_at', '<', $now),
            self::Draft => $notExpired($query->where('is_published', false)),
            self::Upcoming => $notExpired($query->where('is_published', true)->where('starts_at', '>', $now)),
            self::Current => $notExpired($query->where('is_published', true)
                ->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now))),
        };
    }

    /** @return array<string, int> valeur => nombre d'avis (hors avis retirés) */
    public static function counts(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $state) => [
            $state->value => tap(Notice::query(), fn (Builder $query) => $state->filter($query))->count(),
        ])->all();
    }
}

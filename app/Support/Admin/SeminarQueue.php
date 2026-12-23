<?php

namespace App\Support\Admin;

use App\Enums\SeminarRegistrationStatus;
use App\Models\SeminarSession;
use Illuminate\Database\Eloquent\Builder;

/**
 * Onglets de la liste des sessions de formation (?statut=). Une session est « passée » une fois terminée (fin passée,
 * ou début passé depuis plus d'un jour sans fin indiquée), comme au calendrier public (SeminarSession::calendar()).
 */
enum SeminarQueue: string
{
    case ToConfirm = 'a-confirmer';
    case Upcoming = 'a-venir';
    case Drafts = 'brouillons';
    case Past = 'passees';
    case Cancelled = 'annulees';

    public function label(): string
    {
        return match ($this) {
            self::ToConfirm => 'Inscriptions à confirmer',
            self::Upcoming => 'À venir',
            self::Drafts => 'Brouillons',
            self::Past => 'Passées',
            self::Cancelled => 'Annulées',
        };
    }

    /** @param  Builder<SeminarSession>  $query */
    public function filter(Builder $query): void
    {
        match ($this) {
            self::ToConfirm => $query->whereHas('registrations', fn (Builder $query) => $query->where('status', SeminarRegistrationStatus::Pending)),
            self::Upcoming => $query->whereNull('cancelled_at')->where('is_published', true)->where(fn (Builder $query) => self::notFinished($query)),
            self::Drafts => $query->whereNull('cancelled_at')->where('is_published', false)->where(fn (Builder $query) => self::notFinished($query)),
            self::Past => $query->whereNull('cancelled_at')->where(fn (Builder $query) => self::finished($query)),
            self::Cancelled => $query->whereNotNull('cancelled_at'),
        };
    }

    /** Sens du tri par date de début : les prochaines d'abord, les plus récentes d'abord pour l'historique. */
    public function direction(): string
    {
        return in_array($this, [self::Past, self::Cancelled], true) ? 'desc' : 'asc';
    }

    /** @return array<string, int> valeur => nombre de sessions */
    public static function counts(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $tab) => [
            $tab->value => tap(SeminarSession::query(), fn (Builder $query) => $tab->filter($query))->count(),
        ])->all();
    }

    /** @param  Builder<SeminarSession>  $query */
    public static function finished(Builder $query): void
    {
        $query->where('ends_at', '<', now())
            ->orWhere(fn (Builder $query) => $query->whereNull('ends_at')->where('starts_at', '<', now()->subDay()));
    }

    /** @param  Builder<SeminarSession>  $query */
    private static function notFinished(Builder $query): void
    {
        $query->whereNull('starts_at')
            ->orWhere('ends_at', '>=', now())
            ->orWhere(fn (Builder $query) => $query->whereNull('ends_at')->where('starts_at', '>=', now()->subDay()));
    }
}

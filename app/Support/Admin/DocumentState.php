<?php

namespace App\Support\Admin;

use App\Models\Document;
use Illuminate\Database\Eloquent\Builder;

/** Publication d'un document dans l'administration, affichée par <x-admin.status-badge> et filtrée par onglet (?statut=). */
enum DocumentState: string
{
    case Published = 'publies';
    case Unpublished = 'non-publies';

    public static function of(Document $document): self
    {
        return $document->is_published ? self::Published : self::Unpublished;
    }

    public function label(): string
    {
        return match ($this) {
            self::Published => 'Publié',
            self::Unpublished => 'Non publié',
        };
    }

    /** Libellé de l'onglet de la liste. */
    public function tabLabel(): string
    {
        return match ($this) {
            self::Published => 'Publiés',
            self::Unpublished => 'Non publiés',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Published => 'ok',
            self::Unpublished => 'neutral',
        };
    }

    /** @param  Builder<Document>  $query */
    public function filter(Builder $query): void
    {
        $query->where('is_published', $this === self::Published);
    }

    /** @return array<string, int> valeur => nombre de documents (hors documents retirés) */
    public static function counts(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $state) => [
            $state->value => tap(Document::query(), fn (Builder $query) => $state->filter($query))->count(),
        ])->all();
    }
}

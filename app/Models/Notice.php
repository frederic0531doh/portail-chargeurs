<?php

namespace App\Models;

use App\Enums\NoticeKind;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Avis et informations de l’espace invité. */
#[Fillable(['kind', 'title_fr', 'title_en', 'body_fr', 'body_en', 'starts_at', 'ends_at', 'is_published'])]
class Notice extends Model
{
    use HasFactory, HasTranslations, HasUuid, SoftDeletes;

    protected function casts(): array
    {
        return [
            'kind' => NoticeKind::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_published' => 'boolean',
            'push_sent_at' => 'datetime',
        ];
    }

    /** Avis publiés et en cours de validité. */
    #[Scope]
    protected function current(Builder $query): void
    {
        $query->where('is_published', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }
}

<?php

namespace App\Models;

use App\Enums\NoticeKind;
use App\Enums\NoticePushTarget;
use App\Enums\ShipperProfile;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Avis et informations de l’espace invité. Publication, retrait et envoi push : App\Actions\Notice ; `published_at`
 * et les colonnes `push_*` ne se saisissent jamais (hors fillable).
 */
#[Fillable(['kind', 'title_fr', 'title_en', 'body_fr', 'body_en', 'starts_at', 'ends_at', 'is_published'])]
class Notice extends Model
{
    use HasFactory, HasTranslations, HasUuid, LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'kind' => NoticeKind::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'push_sent_at' => 'datetime',
            'push_target' => NoticePushTarget::class,
            'push_target_profile' => ShipperProfile::class,
            'push_recipients' => 'integer',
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

    /** Ordre d'affichage : date affichée (displayedAt()) la plus récente d'abord. */
    #[Scope]
    protected function latestFirst(Builder $query): void
    {
        $query->orderByRaw('coalesce(starts_at, published_at, created_at) desc')->orderByDesc('id');
    }

    /** Date affichée : début de validité, sinon première publication, sinon création (avis antérieurs à published_at). */
    public function displayedAt(): ?Carbon
    {
        return $this->starts_at ?? $this->published_at ?? $this->created_at;
    }

    /** Vrai si la fin de validité est passée. */
    public function isExpired(): bool
    {
        return $this->ends_at !== null && $this->ends_at->isPast();
    }

    /** @return BelongsTo<Organization, $this> structure ciblée par l'envoi push (`push_target = organization`) */
    public function pushTargetOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'push_target_organization_id');
    }
}

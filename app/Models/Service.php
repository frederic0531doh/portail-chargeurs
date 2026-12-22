<?php

namespace App\Models;

use App\Enums\ServiceCategory;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\LogsActivity;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Fiche de l'un des 12 services de l'OIC. Adresse publique : `slug`. */
#[Fillable(['slug', 'code', 'category', 'title_fr', 'title_en', 'summary_fr', 'summary_en', 'body_fr', 'body_en', 'audience_fr', 'audience_en', 'access_note_fr', 'access_note_en', 'requires_account', 'icon', 'cover_path', 'fee_note', 'delay_note', 'position', 'is_published'])]
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory, HasTranslations, HasUuid, LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'category' => ServiceCategory::class,
            'requires_account' => 'boolean',
            'is_published' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Fiches publiées, dans l'ordre d'affichage. */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('is_published', true)->orderBy('position');
    }

    /** @return HasMany<ServiceStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(ServiceStep::class)->orderBy('position');
    }

    /** @return HasMany<ServiceRequirement, $this> pièces à fournir, dans l'ordre de création */
    public function requirements(): HasMany
    {
        return $this->hasMany(ServiceRequirement::class)->orderBy('id');
    }

    /** @return HasMany<Faq, $this> */
    public function faqs(): HasMany
    {
        return $this->hasMany(Faq::class)->orderBy('position');
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }
}

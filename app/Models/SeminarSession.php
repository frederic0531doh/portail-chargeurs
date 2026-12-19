<?php

namespace App\Models;

use App\Enums\SeminarKind;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['kind', 'title_fr', 'title_en', 'description_fr', 'description_en', 'city', 'venue', 'starts_at', 'ends_at', 'capacity', 'fee_xof', 'is_published'])]
class SeminarSession extends Model
{
    use HasFactory, HasTranslations, HasUuid, SoftDeletes;

    protected function casts(): array
    {
        return [
            'kind' => SeminarKind::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_published' => 'boolean',
        ];
    }

    /** @return HasMany<SeminarRegistration, $this> */
    public function registrations(): HasMany
    {
        return $this->hasMany(SeminarRegistration::class);
    }
}

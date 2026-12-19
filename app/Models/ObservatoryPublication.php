<?php

namespace App\Models;

use App\Enums\PublicationKind;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['kind', 'title_fr', 'title_en', 'summary_fr', 'summary_en', 'path', 'published_at', 'is_public'])]
class ObservatoryPublication extends Model
{
    use HasFactory, HasTranslations, HasUuid, SoftDeletes;

    protected function casts(): array
    {
        return [
            'kind' => PublicationKind::class,
            'published_at' => 'datetime',
            'is_public' => 'boolean',
        ];
    }
}

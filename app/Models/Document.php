<?php

namespace App\Models;

use App\Enums\DocumentKind;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/** Document public à télécharger (disque « public »). `path` null : fichier [à fournir]. */
#[Fillable(['service_id', 'title_fr', 'title_en', 'kind', 'path', 'size', 'is_published'])]
class Document extends Model
{
    use HasFactory, HasTranslations, HasUuid, SoftDeletes;

    protected function casts(): array
    {
        return [
            'kind' => DocumentKind::class,
            'is_published' => 'boolean',
        ];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function url(): ?string
    {
        return $this->path ? Storage::disk('public')->url($this->path) : null;
    }
}

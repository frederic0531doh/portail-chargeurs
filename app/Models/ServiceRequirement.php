<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pièce à fournir. */
#[Fillable(['label_fr', 'label_en', 'is_mandatory', 'document_kind'])]
class ServiceRequirement extends Model
{
    use HasFactory, HasTranslations, HasUuid;

    protected function casts(): array
    {
        return [
            'is_mandatory' => 'boolean',
        ];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}

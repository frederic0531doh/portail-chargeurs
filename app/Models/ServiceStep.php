<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Étape « Comment l’obtenir ». */
#[Fillable(['position', 'title_fr', 'title_en', 'text_fr', 'text_en', 'requires_account'])]
class ServiceStep extends Model
{
    use HasFactory, HasTranslations, HasUuid;

    protected function casts(): array
    {
        return [
            'requires_account' => 'boolean',
        ];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}

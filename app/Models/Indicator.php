<?php

namespace App\Models;

use App\Enums\TransportMode;
use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Indicateur de l’Observatoire. `period` : AAAA-MM. */
#[Fillable(['mode', 'key', 'label_fr', 'label_en', 'unit', 'period', 'value', 'source'])]
class Indicator extends Model
{
    use HasFactory, HasTranslations;

    protected function casts(): array
    {
        return [
            'mode' => TransportMode::class,
            'value' => 'decimal:4',
        ];
    }
}

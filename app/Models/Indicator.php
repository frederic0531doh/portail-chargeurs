<?php

namespace App\Models;

use App\Enums\TransportMode;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Indicateur de l’Observatoire : une valeur par `mode`, `key` et `period` (AAAA-MM). Écriture : App\Actions\Observatory ;
 * lecture publique : App\Support\Observatory\IndicatorSeries.
 */
#[Fillable(['mode', 'key', 'label_fr', 'label_en', 'unit', 'period', 'value', 'source'])]
class Indicator extends Model
{
    use HasFactory, HasTranslations, HasUuid, LogsActivity;

    protected function casts(): array
    {
        return [
            'mode' => TransportMode::class,
            'value' => 'decimal:4',
        ];
    }

    /**
     * Valeur écrite comme en base, à 4 décimales (« 12.5000 »), sans passer par un nombre flottant : sert à comparer
     * l'aperçu d'un import à la base. `$value` : nombre décimal déjà validé, point décimal.
     */
    public static function normalizeValue(string $value): string
    {
        $negative = str_starts_with($value, '-');
        [$integer, $decimals] = array_pad(explode('.', ltrim($value, '+-'), 2), 2, '');
        $normalized = (ltrim($integer, '0') ?: '0').'.'.str_pad(substr($decimals, 0, 4), 4, '0');

        return ($negative && $normalized !== '0.0000' ? '-' : '').$normalized;
    }
}

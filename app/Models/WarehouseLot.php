<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lot en entrepôt réel sous douane, avec ses sorties fractionnées : `release_batches` est une liste de
 * `{ released_at, weight_t, volume_m3, reference }`. `released_at` : dernière sortie, lot vide.
 */
#[Fillable(['description', 'weight_t', 'volume_m3', 'entered_at', 'released_at', 'release_batches'])]
class WarehouseLot extends Model
{
    use HasFactory, HasUuid, LogsActivity;

    protected function casts(): array
    {
        return [
            'weight_t' => 'decimal:2',
            'volume_m3' => 'decimal:2',
            'entered_at' => 'datetime',
            'released_at' => 'datetime',
            'release_batches' => 'array',
        ];
    }

    /** @return BelongsTo<FieldRequest, $this> */
    public function fieldRequest(): BelongsTo
    {
        return $this->belongsTo(FieldRequest::class);
    }

    public function isReleased(): bool
    {
        return $this->released_at !== null;
    }

    /** Total déjà sorti, en tonnes ou en m³ (`weight_t`, `volume_m3`). */
    public function releasedTotal(string $measure): float
    {
        return round(array_sum(array_map(fn (array $batch) => (float) ($batch[$measure] ?? 0), $this->release_batches ?? [])), 2);
    }
}

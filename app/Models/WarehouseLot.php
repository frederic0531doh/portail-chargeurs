<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lot en entrepôt réel sous douane, avec ses sorties fractionnées. */
#[Fillable(['description', 'weight_t', 'volume_m3', 'entered_at', 'released_at', 'release_batches'])]
class WarehouseLot extends Model
{
    use HasFactory;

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
}

<?php

namespace App\Models;

use App\Enums\ConvoyEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['type', 'checkpoint_id', 'data', 'occurred_at'])]
class ConvoyEvent extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => ConvoyEventType::class,
            'data' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Convoy, $this> */
    public function convoy(): BelongsTo
    {
        return $this->belongsTo(Convoy::class);
    }

    /** @return BelongsTo<Checkpoint, $this> */
    public function checkpoint(): BelongsTo
    {
        return $this->belongsTo(Checkpoint::class);
    }
}

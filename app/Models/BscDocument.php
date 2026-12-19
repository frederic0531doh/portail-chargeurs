<?php

namespace App\Models;

use App\Enums\BscDocumentKind;
use App\Enums\ReviewStatus;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pièce jointe d’un BSC (disque « private »). */
#[Fillable(['kind', 'path', 'original_name'])]
class BscDocument extends Model
{
    use HasFactory, HasStatus, HasUuid;

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'kind' => BscDocumentKind::class,
            'status' => ReviewStatus::class,
        ];
    }

    /** @return BelongsTo<BscRequest, $this> */
    public function bscRequest(): BelongsTo
    {
        return $this->belongsTo(BscRequest::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** Réponse conservée 24 h pour une clé `Idempotency-Key` (middleware `idempotent`). */
#[Fillable(['scope', 'key', 'request_hash', 'status_code', 'response', 'locked_at', 'expires_at'])]
class IdempotencyKey extends Model
{
    use MassPrunable;

    protected function casts(): array
    {
        return [
            'response' => 'encrypted',
            'locked_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function prunable(): Builder
    {
        return static::query()->where('expires_at', '<', now());
    }
}

<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/** Identifiant public : colonne `uuid`, seule exposée dans les URL et l'API. */
trait HasUuid
{
    protected static function bootHasUuid(): void
    {
        static::creating(function (self $model) {
            $model->uuid ??= (string) Str::uuid7();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}

<?php

namespace App\Models\Concerns;

use App\Support\Reference;

/** Référence métier lisible (BSC-AAAA-NNNNN…), attribuée à la création. */
trait HasReference
{
    abstract public function referencePrefix(): string;

    protected static function bootHasReference(): void
    {
        static::creating(function (self $model) {
            $model->reference ??= Reference::next($model->referencePrefix());
        });
    }
}

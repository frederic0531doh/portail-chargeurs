<?php

namespace App\Actions\Observatory\Concerns;

use App\Models\ObservatoryPublication;

/** Relit la publication sous verrou, dans la transaction de l'action. */
trait LocksPublication
{
    private function lock(ObservatoryPublication $publication): ObservatoryPublication
    {
        $fresh = ObservatoryPublication::query()->lockForUpdate()->findOrFail($publication->getKey());
        $publication->setRawAttributes($fresh->getAttributes(), true);

        return $publication;
    }
}

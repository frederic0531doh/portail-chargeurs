<?php

namespace App\Actions\Convoy;

use App\Exceptions\ActionRefused;
use App\Models\ConvoyEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Retire une alerte (arrêt prolongé, sortie de corridor) de la file de l'administration. Une seule fois. */
class AcknowledgeConvoyAlert
{
    public function handle(ConvoyEvent $event, User $by): ConvoyEvent
    {
        Gate::forUser($by)->authorize('acknowledge', $event);

        return DB::transaction(function () use ($event, $by) {
            $fresh = ConvoyEvent::query()->lockForUpdate()->findOrFail($event->getKey());

            if (! $fresh->isAlert()) {
                throw ActionRefused::because('convoy.not_an_alert');
            }

            if ($fresh->acknowledged_at !== null) {
                throw ActionRefused::because('convoy.alert_acknowledged');
            }

            $event->forceFill(['acknowledged_at' => now(), 'acknowledged_by' => $by->getKey()])->save();
            $event->convoy()->withTrashed()->firstOrFail()->logActivity('convoy_event.acknowledged', ['type' => $event->type->value, 'occurred_at' => $event->occurred_at?->toIso8601String()], $by);

            return $event;
        });
    }
}

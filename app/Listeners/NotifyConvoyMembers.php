<?php

namespace App\Listeners;

use App\Enums\ConvoyEventType;
use App\Enums\ConvoyStatus;
use App\Events\ConvoyEventRecorded;
use App\Events\ConvoyStatusChanged;
use App\Models\Convoy;
use App\Notifications\Convoy\ConvoyUpdated;
use Illuminate\Support\Facades\Notification;

/** Membres actifs de la structure du convoi : départ, arrivée, point de passage, arrêt prolongé, sortie de corridor. */
class NotifyConvoyMembers
{
    public function handleStatusChanged(ConvoyStatusChanged $event): void
    {
        $kind = match (true) {
            $event->status === ConvoyStatus::EnRoute && $event->from === ConvoyStatus::Planned => 'departed',
            $event->status === ConvoyStatus::Arrived => 'arrived',
            default => null, // arrêt et reprise : l'alerte est l'événement `long_stop` ; annulation : faite par la structure
        };

        if ($kind !== null) {
            $this->notify($event->convoy, $kind);
        }
    }

    public function handleEventRecorded(ConvoyEventRecorded $event): void
    {
        $recorded = $event->event;

        if ($recorded->type !== ConvoyEventType::Arrived) { // l'arrivée est annoncée par le changement de statut
            $this->notify($recorded->convoy, $recorded->type->value, $recorded->checkpoint?->name, $recorded->data['minutes'] ?? null);
        }
    }

    private function notify(Convoy $convoy, string $kind, ?string $checkpoint = null, ?int $minutes = null): void
    {
        $recipients = $convoy->organization()->firstOrFail()->members()->where('is_active', true)->get();

        Notification::send($recipients, new ConvoyUpdated($convoy->withoutRelations(), $kind, $checkpoint, $minutes));
    }
}

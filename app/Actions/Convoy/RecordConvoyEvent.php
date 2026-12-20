<?php

namespace App\Actions\Convoy;

use App\Enums\ConvoyEventType;
use App\Events\ConvoyEventRecorded;
use App\Models\Checkpoint;
use App\Models\Convoy;
use App\Models\ConvoyEvent;
use Carbon\CarbonInterface;

/**
 * Événement du suivi (système). `data` ne contient que des identifiants publics, des durées et des coordonnées :
 * jamais d'immatriculation ni de nom.
 */
class RecordConvoyEvent
{
    /** @param  array<string, mixed>  $data */
    public function handle(Convoy $convoy, ConvoyEventType $type, CarbonInterface $occurredAt, ?Checkpoint $checkpoint = null, array $data = []): ConvoyEvent
    {
        $event = $convoy->events()->create([
            'type' => $type,
            'checkpoint_id' => $checkpoint?->getKey(),
            'data' => $data ?: null,
            'occurred_at' => $occurredAt,
        ]);

        ConvoyEventRecorded::dispatch($event->setRelation('convoy', $convoy->withoutRelations())->setRelation('checkpoint', $checkpoint));

        return $event;
    }
}

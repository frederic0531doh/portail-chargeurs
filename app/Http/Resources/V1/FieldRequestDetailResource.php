<?php

namespace App\Http\Resources\V1;

use App\Models\FieldRequest;
use App\Models\ParkingStay;
use App\Models\WarehouseLot;
use App\Support\Field\FieldRequestFields;
use Illuminate\Http\Request;

/**
 * Détail : informations manquantes, paiement, mission d'escorte (sans le rapport, réservé à l'OIC), entrées et sorties
 * du parc, lots en entrepôt.
 *
 * @mixin FieldRequest
 */
class FieldRequestDetailResource extends FieldRequestResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $mission = $this->escortMission;

        return [
            ...parent::toArray($request),
            'missing_fields' => $this->isEditable() ? FieldRequestFields::missing($this->resource) : [],
            'payment' => $this->latestPayment ? new PaymentResource($this->latestPayment->setRelation('payable', $this->resource)) : null,
            'escort_mission' => $mission ? [
                'status' => $mission->status->value,
                'status_label' => $mission->status->label(),
                'status_color' => $mission->status->color(),
                'team_label' => $mission->team_label,
                'departure_at' => $mission->departure_at?->toIso8601String(),
                'route' => $mission->route ?? [],
            ] : null,
            'parking_stays' => $this->parkingStays->map(fn (ParkingStay $stay) => [
                'uuid' => $stay->uuid,
                'plate' => $stay->plate,
                'checked_in_at' => $stay->checked_in_at?->toIso8601String(),
                'checked_out_at' => $stay->checked_out_at?->toIso8601String(),
            ])->values(),
            'warehouse_lots' => $this->warehouseLots->map(fn (WarehouseLot $lot) => [
                'uuid' => $lot->uuid,
                'description' => $lot->description,
                'weight_t' => $lot->weight_t === null ? null : (float) $lot->weight_t,
                'volume_m3' => $lot->volume_m3 === null ? null : (float) $lot->volume_m3,
                'entered_at' => $lot->entered_at?->toIso8601String(),
                'released_at' => $lot->released_at?->toIso8601String(),
                'released' => ['weight_t' => $lot->releasedTotal('weight_t'), 'volume_m3' => $lot->releasedTotal('volume_m3')],
                'batches' => $lot->release_batches ?? [],
            ])->values(),
        ];
    }
}

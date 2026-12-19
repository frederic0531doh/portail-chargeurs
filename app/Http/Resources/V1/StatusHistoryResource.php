<?php

namespace App\Http\Resources\V1;

use App\Enums\UserType;
use App\Models\StatusHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Le chargeur lit d'où vient le changement, jamais le nom d'un agent. La relation `subject` est fournie par le
 * contrôleur du module.
 *
 * @mixin StatusHistory
 */
class StatusHistoryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'from' => $this->from,
            'to' => $this->to,
            'to_label' => $this->subject->currentStatus()::from($this->to)->label(),
            'comment' => $this->comment,
            'by' => match ($this->user?->type) {
                UserType::Staff => 'oic',
                UserType::Shipper => 'shipper',
                null => 'system',
            },
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

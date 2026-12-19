<?php

namespace App\Http\Resources\V1;

use App\Support\Shipper\Files;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Dossier de n'importe quel service : tableau de bord et recherche. `type` indique l'écran à ouvrir. */
class ShipperFileResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Model $file */
        $file = $this->resource;

        return [
            'type' => Files::type($file),
            'uuid' => $file->uuid,
            'reference' => $file->reference,
            'subject' => Files::subject($file),
            'status' => $file->currentStatus()->value,
            'status_label' => $file->currentStatus()->label(),
            'status_color' => $file->currentStatus()->color(),
            'created_at' => $file->created_at?->toIso8601String(),
        ];
    }
}

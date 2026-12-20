<?php

namespace App\Models;

use App\Enums\CheckpointKind;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\LogsActivity;
use App\Support\Convoy\Geo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Point de passage ou zone de geofencing, défini par l'OIC. */
#[Fillable(['name', 'lat', 'lng', 'radius_m', 'kind'])]
class Checkpoint extends Model
{
    use HasFactory, HasUuid, LogsActivity;

    protected function casts(): array
    {
        return [
            'kind' => CheckpointKind::class,
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
        ];
    }

    /** Le point est-il dans le rayon de la zone ? */
    public function contains(float $lat, float $lng): bool
    {
        return Geo::distance((float) $this->lat, (float) $this->lng, $lat, $lng) <= $this->radius_m;
    }
}

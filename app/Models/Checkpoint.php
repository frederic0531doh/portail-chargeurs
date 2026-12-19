<?php

namespace App\Models;

use App\Enums\CheckpointKind;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Point de passage ou zone de geofencing. */
#[Fillable(['name', 'lat', 'lng', 'radius_m', 'kind'])]
class Checkpoint extends Model
{
    use HasFactory, HasUuid;

    protected function casts(): array
    {
        return [
            'kind' => CheckpointKind::class,
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
        ];
    }
}

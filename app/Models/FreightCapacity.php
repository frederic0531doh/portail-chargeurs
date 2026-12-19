<?php

namespace App\Models;

use App\Enums\FreightCapacityStatus;
use App\Enums\TruckType;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Camions proposés par un transporteur. */
#[Fillable(['origin', 'destination', 'truck_type', 'capacity_t', 'trucks_count', 'available_from', 'available_to'])]
class FreightCapacity extends Model
{
    use HasFactory, HasStatus, HasUuid, SoftDeletes;

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return [
            'status' => FreightCapacityStatus::class,
            'truck_type' => TruckType::class,
            'capacity_t' => 'decimal:2',
            'available_from' => 'date',
            'available_to' => 'date',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}

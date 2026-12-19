<?php

namespace App\Models;

use App\Enums\ConvoyStatus;
use App\Models\Concerns\HasReference;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Convoi suivi par géolocalisation. */
#[Fillable(['origin', 'destination', 'eta'])]
class Convoy extends Model
{
    use HasFactory, HasReference, HasStatus, HasUuid, SoftDeletes;

    protected $attributes = ['status' => 'planned'];

    protected function casts(): array
    {
        return [
            'status' => ConvoyStatus::class,
            'escorted' => 'boolean',
            'departed_at' => 'datetime',
            'eta' => 'datetime',
            'arrived_at' => 'datetime',
            'last_position_at' => 'datetime',
        ];
    }

    public function referencePrefix(): string
    {
        return 'CV';
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<FieldRequest, $this> */
    public function escortRequest(): BelongsTo
    {
        return $this->belongsTo(FieldRequest::class, 'escort_request_id');
    }

    /** @return HasMany<DutDocument, $this> */
    public function duts(): HasMany
    {
        return $this->hasMany(DutDocument::class);
    }

    /** @return HasMany<ConvoyEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ConvoyEvent::class);
    }

    /** @return BelongsToMany<Vehicle, $this, ConvoyVehicle> */
    public function vehicles(): BelongsToMany
    {
        return $this->belongsToMany(Vehicle::class, 'convoy_vehicles')->using(ConvoyVehicle::class)->withPivot('dut_document_id')->withTimestamps();
    }
}

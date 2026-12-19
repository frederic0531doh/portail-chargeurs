<?php

namespace App\Models;

use App\Enums\DutStatus;
use App\Models\Concerns\HasReference;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Document Unique des Transports. */
#[Fillable(['client_uuid', 'carrier_name', 'tractor_plate', 'trailer_plate', 'driver_name', 'driver_phone', 'driver_license', 'origin', 'destination', 'goods_description', 'weight_kg', 'departure_at'])]
#[Hidden(['qr_token'])]
class DutDocument extends Model
{
    use HasFactory, HasReference, HasStatus, HasUuid, SoftDeletes;

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'status' => DutStatus::class,
            'weight_kg' => 'decimal:2',
            'departure_at' => 'datetime',
            'arrived_at' => 'datetime',
        ];
    }

    public function referencePrefix(): string
    {
        return 'DUT';
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function carrier(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'carrier_organization_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<BscRequest, $this> */
    public function bscRequest(): BelongsTo
    {
        return $this->belongsTo(BscRequest::class);
    }

    /** @return BelongsTo<Convoy, $this> */
    public function convoy(): BelongsTo
    {
        return $this->belongsTo(Convoy::class);
    }
}

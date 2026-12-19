<?php

namespace App\Models;

use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Models\Concerns\HasReference;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Demande de terrain : parc, entrepôt réel sous douane, transit ou escorte. */
#[Fillable(['client_uuid', 'type', 'requested_for', 'details'])]
class FieldRequest extends Model
{
    use HasFactory, HasReference, HasStatus, HasUuid, SoftDeletes;

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'type' => FieldRequestType::class,
            'status' => FieldRequestStatus::class,
            'requested_for' => 'datetime',
            'details' => 'array',
            'confirmed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<BscRequest, $this> */
    public function bscRequest(): BelongsTo
    {
        return $this->belongsTo(BscRequest::class);
    }

    /** @return BelongsTo<DutDocument, $this> */
    public function dutDocument(): BelongsTo
    {
        return $this->belongsTo(DutDocument::class);
    }

    /** @return BelongsTo<Convoy, $this> */
    public function convoy(): BelongsTo
    {
        return $this->belongsTo(Convoy::class);
    }

    /** @return HasMany<ParkingStay, $this> */
    public function parkingStays(): HasMany
    {
        return $this->hasMany(ParkingStay::class);
    }

    /** @return HasOne<EscortMission, $this> */
    public function escortMission(): HasOne
    {
        return $this->hasOne(EscortMission::class);
    }

    /** @return HasMany<WarehouseLot, $this> */
    public function warehouseLots(): HasMany
    {
        return $this->hasMany(WarehouseLot::class);
    }

    /** @return MorphMany<Payment, $this> */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    public function referencePrefix(): string
    {
        return $this->type->referencePrefix();
    }
}

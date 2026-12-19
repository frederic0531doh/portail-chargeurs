<?php

namespace App\Models;

use App\Enums\BscStatus;
use App\Enums\Packaging;
use App\Models\Concerns\HasReference;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Bordereau de Suivi de Cargaison. */
#[Fillable(['client_uuid', 'vessel_name', 'voyage_number', 'bill_of_lading', 'port_of_loading', 'port_of_discharge', 'eta', 'shipper_name', 'consignee_name', 'goods_description', 'hs_code', 'packaging', 'containers_count', 'container_numbers', 'gross_weight_kg', 'fob_value', 'currency'])]
class BscRequest extends Model
{
    use HasFactory, HasReference, HasStatus, HasUuid, SoftDeletes;

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'status' => BscStatus::class,
            'packaging' => Packaging::class,
            'eta' => 'date',
            'container_numbers' => 'array',
            'gross_weight_kg' => 'decimal:2',
            'fob_value' => 'decimal:2',
            'submitted_at' => 'datetime',
            'validated_at' => 'datetime',
        ];
    }

    public function referencePrefix(): string
    {
        return 'BSC';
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
    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    /** @return HasMany<BscDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(BscDocument::class);
    }

    /** @return HasMany<DutDocument, $this> */
    public function duts(): HasMany
    {
        return $this->hasMany(DutDocument::class);
    }

    /** @return MorphMany<Payment, $this> */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }
}

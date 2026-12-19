<?php

namespace App\Models;

use App\Enums\FreightOfferStatus;
use App\Enums\TruckType;
use App\Models\Concerns\HasReference;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Offre de fret publiée par un chargeur. */
#[Fillable(['client_uuid', 'origin', 'destination', 'goods_type', 'goods_description', 'weight_t', 'truck_type', 'pickup_date', 'closing_at', 'budget_xof'])]
class FreightOffer extends Model
{
    use HasFactory, HasReference, HasStatus, HasUuid, SoftDeletes;

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'status' => FreightOfferStatus::class,
            'truck_type' => TruckType::class,
            'weight_t' => 'decimal:2',
            'pickup_date' => 'date',
            'closing_at' => 'datetime',
        ];
    }

    public function referencePrefix(): string
    {
        return 'FRET';
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return HasMany<FreightProposal, $this> */
    public function proposals(): HasMany
    {
        return $this->hasMany(FreightProposal::class);
    }

    /** @return BelongsTo<FreightProposal, $this> */
    public function awardedProposal(): BelongsTo
    {
        return $this->belongsTo(FreightProposal::class, 'awarded_proposal_id');
    }
}

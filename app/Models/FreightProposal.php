<?php

namespace App\Models;

use App\Enums\FreightProposalStatus;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Proposition d’un transporteur sur une offre de fret. */
#[Fillable(['price_xof', 'trucks_count', 'message'])]
class FreightProposal extends Model
{
    use HasFactory, HasStatus, HasUuid, SoftDeletes;

    protected $attributes = ['status' => 'pending', 'trucks_count' => 1];

    protected function casts(): array
    {
        return [
            'status' => FreightProposalStatus::class,
            'price_xof' => 'integer',
            'trucks_count' => 'integer',
        ];
    }

    /** @return BelongsTo<FreightOffer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(FreightOffer::class, 'freight_offer_id');
    }

    /**
     * Structure du transporteur.
     *
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

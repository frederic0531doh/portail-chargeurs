<?php

namespace App\Models;

use App\Enums\FreightOfferStatus;
use App\Enums\FreightProposalStatus;
use App\Enums\TruckType;
use App\Enums\VerificationStatus;
use App\Models\Concerns\HasReference;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Offre de fret publiée par un chargeur (docs/portail/domaine.md, « Règles de la Bourse de Fret »). */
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
            'budget_xof' => 'integer',
            'pickup_date' => 'date',
            'closing_at' => 'datetime',
            'published_at' => 'datetime',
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

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<FreightProposal, $this> */
    public function proposals(): HasMany
    {
        return $this->hasMany(FreightProposal::class);
    }

    /** @return HasMany<FreightProposal, $this> */
    public function pendingProposals(): HasMany
    {
        return $this->proposals()->where('status', FreightProposalStatus::Pending);
    }

    /** @return BelongsTo<FreightProposal, $this> */
    public function awardedProposal(): BelongsTo
    {
        return $this->belongsTo(FreightProposal::class, 'awarded_proposal_id');
    }

    /**
     * Place de marché : offres ouvertes, non clôturées, d'une structure encore vérifiée.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function marketplace(Builder $query): void
    {
        $query->where('status', FreightOfferStatus::Open)->where('closing_at', '>', now())
            ->whereHas('organization', fn (Builder $organization) => $organization->where('verification_status', VerificationStatus::Verified));
    }

    /**
     * Référence, trajet ou marchandise.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $term = trim(str_replace(['\\', '%', '_'], '', $term));

        $query->where(function (Builder $query) use ($term) {
            foreach (['reference', 'origin', 'destination', 'goods_type', 'goods_description'] as $column) {
                $query->orWhereLike($column, "%{$term}%");
            }
        });
    }

    /** Seul un brouillon se modifie. */
    public function isEditable(): bool
    {
        return $this->status === FreightOfferStatus::Draft;
    }

    /** Ouverte et avant sa date de clôture : reçoit des propositions et des décisions. */
    public function isReceivingProposals(): bool
    {
        return $this->status === FreightOfferStatus::Open && $this->closing_at !== null && $this->closing_at->isFuture();
    }
}

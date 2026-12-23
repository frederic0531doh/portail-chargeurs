<?php

namespace App\Models;

use App\Actions\Bsc\CompleteBscPayment;
use App\Enums\BscFeeDecision;
use App\Enums\BscStatus;
use App\Enums\GuceStatus;
use App\Enums\Packaging;
use App\Models\Concerns\HasReference;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\PaidOnce;
use App\Models\Contracts\Payable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Bordereau de Suivi de Cargaison. */
#[Fillable(['client_uuid', 'vessel_name', 'voyage_number', 'bill_of_lading', 'port_of_loading', 'port_of_discharge', 'eta', 'shipper_name', 'consignee_name', 'goods_description', 'hs_code', 'packaging', 'containers_count', 'container_numbers', 'gross_weight_kg', 'fob_value', 'currency'])]
class BscRequest extends Model implements Payable
{
    use HasFactory, HasReference, HasStatus, HasUuid, PaidOnce, SoftDeletes;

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
            'fee_decision' => BscFeeDecision::class,
            'fee_decided_at' => 'datetime',
            'guce_status' => GuceStatus::class,
            'guce_sent_at' => 'datetime',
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

    /** Agent instructeur. @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** Agent qui a fixé les frais. @return BelongsTo<User, $this> */
    public function feeDecider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fee_decided_by');
    }

    /** @return HasMany<BscDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(BscDocument::class)->oldest('id')->chaperone('bscRequest');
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

    /** @return MorphOne<Payment, $this> */
    public function latestPayment(): MorphOne
    {
        return $this->morphOne(Payment::class, 'payable')->latestOfMany();
    }

    /** Le chargeur peut modifier les informations et les pièces. */
    public function isEditable(): bool
    {
        return in_array($this->status, [BscStatus::Draft, BscStatus::Incomplete], true);
    }

    /**
     * Transmission au GUCE telle qu'elle est présentée au chargeur : un échec reste « en cours », les agents le relancent.
     * Toute sortie vers le chargeur passe par ici ; `guce_status` est réservé à l'administration.
     */
    public function guceStatusForShipper(): ?GuceStatus
    {
        return $this->guce_status === GuceStatus::Failed ? GuceStatus::Pending : $this->guce_status;
    }

    public function amountDue(): ?int
    {
        return $this->status === BscStatus::AwaitingPayment && $this->fee_decision === BscFeeDecision::Charged
            ? (int) $this->amount_xof
            : null;
    }

    public function paymentConfirmed(Payment $payment): void
    {
        app(CompleteBscPayment::class)->handle($this, $payment);
    }
}

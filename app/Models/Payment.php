<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Paiement en francs CFA entiers. */
class Payment extends Model
{
    use HasFactory, HasStatus, HasUuid;

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount_xof' => 'integer',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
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

    /**
     * Agent `finance` qui a enregistré le remboursement.
     *
     * @return BelongsTo<User, $this>
     */
    public function refunder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    /** BSC, demande de terrain, carte du chargeur ou inscription à un séminaire. */
    public function payable(): MorphTo
    {
        return $this->morphTo();
    }
}

<?php

namespace App\Models;

use App\Enums\FreightCapacityStatus;
use App\Enums\TruckType;
use App\Enums\VerificationStatus;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Camions proposés par un transporteur. */
#[Fillable(['origin', 'destination', 'truck_type', 'capacity_t', 'trucks_count', 'available_from', 'available_to'])]
class FreightCapacity extends Model
{
    use HasFactory, HasStatus, HasUuid, SoftDeletes;

    protected $attributes = ['status' => 'open', 'trucks_count' => 1];

    protected function casts(): array
    {
        return [
            'status' => FreightCapacityStatus::class,
            'truck_type' => TruckType::class,
            'capacity_t' => 'decimal:2',
            'trucks_count' => 'integer',
            'available_from' => 'date',
            'available_to' => 'date',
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
     * Place de marché : camions `open`, encore disponibles aujourd'hui ou plus tard (heure d'Abidjan), d'une structure
     * encore vérifiée.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function available(Builder $query): void
    {
        $query->where('status', FreightCapacityStatus::Open)->notPast()
            ->whereHas('organization', fn (Builder $organization) => $organization->where('verification_status', VerificationStatus::Verified));
    }

    /**
     * Dernier jour de disponibilité pas encore passé : `available_to`, ou `available_from` sans date de fin.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function notPast(Builder $query): void
    {
        $query->whereRaw('coalesce(available_to, available_from) >= ?', [self::today()]);
    }

    /**
     * Disponibilité passée : à expirer.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function past(Builder $query): void
    {
        $query->whereRaw('coalesce(available_to, available_from) < ?', [self::today()]);
    }

    /** Jour courant à Abidjan, au format des colonnes `date`. */
    public static function today(): string
    {
        return now(config('portail.timezone'))->toDateString();
    }
}

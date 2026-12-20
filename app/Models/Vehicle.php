<?php

namespace App\Models;

use App\Enums\TruckType;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Camion d'une structure. Le boîtier GPS (`tracker_id`) n'est attribué que par l'OIC. */
#[Fillable(['plate', 'type'])]
#[Hidden(['tracker_id'])]
class Vehicle extends Model
{
    use HasFactory, HasUuid, LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'type' => TruckType::class,
        ];
    }

    /** Immatriculation comparable : majuscules, sans espaces ni tirets. */
    public static function comparablePlate(?string $plate): string
    {
        return strtoupper(str_replace([' ', '-'], '', (string) $plate));
    }

    public function isTracked(): bool
    {
        return filled($this->tracker_id);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return HasMany<VehiclePosition, $this> */
    public function positions(): HasMany
    {
        return $this->hasMany(VehiclePosition::class);
    }

    /** @return BelongsToMany<Convoy, $this, ConvoyVehicle> */
    public function convoys(): BelongsToMany
    {
        return $this->belongsToMany(Convoy::class, 'convoy_vehicles')->using(ConvoyVehicle::class)
            ->withPivot(['id', 'dut_document_id', 'last_position_at', 'resting_since', 'long_stop_at', 'arrived_at'])->withTimestamps();
    }

    /** @return BelongsToMany<Convoy, $this, ConvoyVehicle> convoi non terminé du véhicule (un au plus) */
    public function activeConvoys(): BelongsToMany
    {
        return $this->convoys()->whereIn('convoys.status', Convoy::ACTIVE);
    }

    /**
     * Immatriculation, avec ou sans espaces ni tirets.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $plate = self::comparablePlate(str_replace(['\\', '%', '_'], '', $term));

        if ($plate !== '') {
            $query->whereRaw("replace(replace(plate, ' ', ''), '-', '') like ?", ["%{$plate}%"]);
        }
    }
}

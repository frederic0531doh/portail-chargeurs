<?php

namespace App\Models;

use App\Enums\ParkingSite;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Parc de stationnement des camions. `capacity` null : [à fournir]. */
#[Fillable(['name', 'site', 'address', 'lat', 'lng', 'capacity', 'opening_hours', 'is_active'])]
class Parking extends Model
{
    use HasFactory, HasUuid, LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'site' => ParkingSite::class,
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'capacity' => 'integer',
            'occupied' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<ParkingStay, $this> */
    public function stays(): HasMany
    {
        return $this->hasMany(ParkingStay::class);
    }

    /**
     * Camions entrés et pas encore sortis.
     *
     * @return HasMany<ParkingStay, $this>
     */
    public function openStays(): HasMany
    {
        return $this->stays()->whereNull('checked_out_at');
    }

    /** Capacité connue et atteinte : aucune nouvelle entrée. */
    public function isFull(): bool
    {
        return $this->capacity !== null && $this->occupied >= $this->capacity;
    }

    /** Places libres, ou null tant que la capacité n’est pas connue. */
    public function availableSpaces(): ?int
    {
        return $this->capacity === null ? null : max(0, $this->capacity - $this->occupied);
    }
}

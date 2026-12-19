<?php

namespace App\Models;

use App\Enums\ParkingSite;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Parc de stationnement des camions. `capacity` null : [à fournir]. */
#[Fillable(['name', 'site', 'address', 'lat', 'lng', 'capacity', 'opening_hours', 'is_active'])]
class Parking extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    protected function casts(): array
    {
        return [
            'site' => ParkingSite::class,
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<ParkingStay, $this> */
    public function stays(): HasMany
    {
        return $this->hasMany(ParkingStay::class);
    }

    /** Places libres, ou null tant que la capacité n’est pas connue. */
    public function availableSpaces(): ?int
    {
        return $this->capacity === null ? null : max(0, $this->capacity - $this->occupied);
    }
}

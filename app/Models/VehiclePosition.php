<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Point GPS. Table volumineuse, sans created_at ni updated_at. */
#[Fillable(['vehicle_id', 'lat', 'lng', 'speed_kmh', 'heading', 'recorded_at'])]
class VehiclePosition extends Model
{
    use HasFactory, MassPrunable;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'speed_kmh' => 'decimal:1',
            'recorded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** Purge quotidienne (`model:prune`) au-delà de `settings.gps_retention_days` ; aucune tant que la durée est [à fournir]. */
    public function prunable(): Builder
    {
        $days = Setting::get('gps_retention_days');

        return is_numeric($days) && (int) $days > 0
            ? static::query()->where('recorded_at', '<', now()->subDays((int) $days))
            : static::query()->whereRaw('1 = 0');
    }
}

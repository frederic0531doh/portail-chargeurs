<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** Camion d'un convoi, avec son DUT et l'état de son suivi (dernier point traité, arrêt en cours, arrivée). */
class ConvoyVehicle extends Pivot
{
    protected $table = 'convoy_vehicles';

    public $incrementing = true;

    protected function casts(): array
    {
        return [
            'last_position_at' => 'datetime',
            'resting_since' => 'datetime',
            'long_stop_at' => 'datetime',
            'arrived_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Convoy, $this> */
    public function convoy(): BelongsTo
    {
        return $this->belongsTo(Convoy::class);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    /** @return BelongsTo<DutDocument, $this> */
    public function dutDocument(): BelongsTo
    {
        return $this->belongsTo(DutDocument::class);
    }
}

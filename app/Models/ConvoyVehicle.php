<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** Camion d'un convoi, avec son DUT. */
class ConvoyVehicle extends Pivot
{
    protected $table = 'convoy_vehicles';

    public $incrementing = true;

    /** @return BelongsTo<DutDocument, $this> */
    public function dutDocument(): BelongsTo
    {
        return $this->belongsTo(DutDocument::class);
    }
}

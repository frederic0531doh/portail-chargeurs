<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Entrée et sortie d’un camion dans un parc. */
#[Fillable(['plate', 'checked_in_at', 'checked_out_at'])]
class ParkingStay extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<FieldRequest, $this> */
    public function fieldRequest(): BelongsTo
    {
        return $this->belongsTo(FieldRequest::class);
    }

    /** @return BelongsTo<Parking, $this> */
    public function parking(): BelongsTo
    {
        return $this->belongsTo(Parking::class);
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }
}

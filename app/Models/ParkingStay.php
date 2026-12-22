<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Entrée et sortie d’un camion dans un parc, saisies par l’OIC (CheckInTruck, CheckOutTruck). */
#[Fillable(['plate', 'checked_in_at', 'checked_out_at'])]
class ParkingStay extends Model
{
    use HasFactory, HasUuid;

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

    /** @return BelongsTo<User, $this> */
    public function checkedOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_out_by');
    }

    /** Camion encore dans le parc. */
    public function isOpen(): bool
    {
        return $this->checked_out_at === null;
    }
}

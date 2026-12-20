<?php

namespace App\Models;

use App\Enums\ConvoyEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Événement du suivi d'un convoi. Arrêt prolongé et sortie de corridor sont des alertes, à acquitter par l'OIC. */
#[Fillable(['type', 'checkpoint_id', 'data', 'occurred_at'])]
class ConvoyEvent extends Model
{
    use HasFactory;

    public const ALERTS = [ConvoyEventType::LongStop, ConvoyEventType::GeofenceExit];

    protected function casts(): array
    {
        return [
            'type' => ConvoyEventType::class,
            'data' => 'array',
            'occurred_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Convoy, $this> */
    public function convoy(): BelongsTo
    {
        return $this->belongsTo(Convoy::class);
    }

    /** @return BelongsTo<Checkpoint, $this> */
    public function checkpoint(): BelongsTo
    {
        return $this->belongsTo(Checkpoint::class);
    }

    /** @return BelongsTo<User, $this> agent qui a acquitté l'alerte */
    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function isAlert(): bool
    {
        return in_array($this->type, self::ALERTS, true);
    }

    /**
     * Alertes encore à traiter : file « Alertes » de l'administration.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function pendingAlerts(Builder $query): void
    {
        $query->whereIn('type', self::ALERTS)->whereNull('acknowledged_at');
    }
}

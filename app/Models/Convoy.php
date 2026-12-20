<?php

namespace App\Models;

use App\Enums\ConvoyStatus;
use App\Models\Concerns\HasReference;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Convoi suivi par géolocalisation (docs/portail/domaine.md, « Règles des convois »). */
#[Fillable(['origin', 'destination', 'eta'])]
class Convoy extends Model
{
    use HasFactory, HasReference, HasStatus, HasUuid, SoftDeletes;

    /** Convoi non terminé : un véhicule n'en a qu'un à la fois, et seuls ses points sont stockés. */
    public const ACTIVE = [ConvoyStatus::Planned, ConvoyStatus::EnRoute, ConvoyStatus::Stopped];

    /** En route, arrêté ou non : positions publiées sur un lien de partage, véhicules surveillés. */
    public const MOVING = [ConvoyStatus::EnRoute, ConvoyStatus::Stopped];

    protected $attributes = ['status' => 'planned'];

    protected function casts(): array
    {
        return [
            'status' => ConvoyStatus::class,
            'escorted' => 'boolean',
            'departed_at' => 'datetime',
            'eta' => 'datetime',
            'arrived_at' => 'datetime',
            'last_position_at' => 'datetime',
        ];
    }

    public function referencePrefix(): string
    {
        return 'CV';
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<FieldRequest, $this> */
    public function escortRequest(): BelongsTo
    {
        return $this->belongsTo(FieldRequest::class, 'escort_request_id');
    }

    /** @return BelongsTo<Checkpoint, $this> zone de destination, pour l'arrivée automatique */
    public function destinationCheckpoint(): BelongsTo
    {
        return $this->belongsTo(Checkpoint::class, 'destination_checkpoint_id');
    }

    /** @return HasMany<DutDocument, $this> */
    public function duts(): HasMany
    {
        return $this->hasMany(DutDocument::class);
    }

    /** @return HasMany<ConvoyEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ConvoyEvent::class);
    }

    /** @return BelongsToMany<Vehicle, $this, ConvoyVehicle> */
    public function vehicles(): BelongsToMany
    {
        return $this->belongsToMany(Vehicle::class, 'convoy_vehicles')->using(ConvoyVehicle::class)
            ->withPivot(['id', 'dut_document_id', 'last_position_at', 'resting_since', 'long_stop_at', 'arrived_at'])->withTimestamps();
    }

    /** @return HasMany<ConvoyVehicle, $this> lignes du convoi, une par véhicule */
    public function convoyVehicles(): HasMany
    {
        return $this->hasMany(ConvoyVehicle::class);
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereIn('status', self::ACTIVE);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    public function isMoving(): bool
    {
        return in_array($this->status, self::MOVING, true);
    }

    /** Progression connue (1 à 100), ou null : elle n'est pas calculée tant qu'aucun tracé de référence n'existe. */
    public function knownProgress(): ?int
    {
        return $this->progress > 0 ? min(100, (int) $this->progress) : null;
    }
}

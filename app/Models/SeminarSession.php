<?php

namespace App\Models;

use App\Enums\SeminarKind;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\LogsActivity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Session de formation (séminaire, atelier, colloque). Écriture : App\Actions\Seminar (docs/portail/domaine.md,
 * « Règles des séminaires »). `capacity` null : places non comptées ; `fee_xof` null ou 0 : rien à payer en ligne.
 */
#[Fillable(['kind', 'title_fr', 'title_en', 'description_fr', 'description_en', 'city', 'venue', 'starts_at', 'ends_at', 'capacity', 'fee_xof', 'is_published'])]
class SeminarSession extends Model
{
    use HasFactory, HasTranslations, HasUuid, LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'kind' => SeminarKind::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'capacity' => 'integer',
            'fee_xof' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    /** @return HasMany<SeminarRegistration, $this> */
    public function registrations(): HasMany
    {
        return $this->hasMany(SeminarRegistration::class);
    }

    /**
     * Inscriptions qui occupent une place : en attente, confirmées, présentes.
     *
     * @return HasMany<SeminarRegistration, $this>
     */
    public function activeRegistrations(): HasMany
    {
        return $this->registrations()->whereIn('status', SeminarRegistration::HOLDING_SEAT);
    }

    /**
     * Calendrier public : sessions publiées qui ne sont pas terminées (annulées comprises, pour prévenir les inscrits).
     *
     * @param  Builder<self>  $query
     */
    public function scopeCalendar(Builder $query): void
    {
        $query->where('is_published', true)->where(fn (Builder $query) => $query
            ->whereNull('starts_at')
            ->orWhere('ends_at', '>=', now())
            ->orWhere(fn (Builder $query) => $query->whereNull('ends_at')->where('starts_at', '>=', now()->subDay())));
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function hasStarted(): bool
    {
        return $this->starts_at !== null && $this->starts_at->lte(now());
    }

    /** Tarif à payer en ligne, ou null (tarif inconnu ou nul). */
    public function fee(): ?int
    {
        return $this->fee_xof > 0 ? $this->fee_xof : null;
    }

    /** Inscriptions possibles : publiée, datée, non annulée, pas encore commencée. Les places sont comptées à part. */
    public function acceptsRegistrations(): bool
    {
        return $this->is_published && ! $this->trashed() && ! $this->isCancelled() && $this->starts_at !== null && ! $this->hasStarted();
    }

    /** Places restantes, ou null si elles ne sont pas comptées. Utilise `active_registrations_count` s'il est chargé. */
    public function seatsLeft(): ?int
    {
        if ($this->capacity === null) {
            return null;
        }

        $taken = $this->active_registrations_count ?? $this->activeRegistrations()->count();

        return max(0, $this->capacity - (int) $taken);
    }

    /** Limite d'annulation par le chargeur (`portail.seminars.cancellation_hours` avant le début), ou null sans date. */
    public function cancellationDeadline(): ?CarbonImmutable
    {
        return $this->starts_at?->toImmutable()->subHours((int) config('portail.seminars.cancellation_hours'));
    }
}

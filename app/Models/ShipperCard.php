<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\ShipperCardStatus;
use App\Events\ShipperCardChanged;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use App\Models\Contracts\Payable;
use App\Support\PortailUrl;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Carte du chargeur : une par structure, renouvelée sur la même ligne (docs/portail/domaine.md, « Règles de la carte du
 * chargeur »). Format du numéro : [à fournir], saisi par l'agent à l'émission.
 */
#[Hidden(['qr_token'])]
class ShipperCard extends Model implements Payable
{
    use HasFactory, HasStatus, HasUuid, SoftDeletes;

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'status' => ShipperCardStatus::class,
            'issued_at' => 'datetime',
            'expires_at' => 'datetime',
            'requested_at' => 'datetime',
            'amount_xof' => 'integer',
            'reminder_days' => 'integer',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return MorphMany<Payment, $this> */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    /** Référence affichée par les paiements et les reçus : le numéro, une fois la carte émise. */
    protected function reference(): Attribute
    {
        return Attribute::get(fn () => $this->number);
    }

    /**
     * Numéro contenant le terme (recherche globale de l'administration), cartes émises seulement. Les caractères
     * `\`, `%` et `_` sont retirés ; un terme vide ne trouve rien.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function searchNumber(Builder $query, string $term): void
    {
        $term = trim(str_replace(['\\', '%', '_'], '', $term));

        if ($term === '') {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereNotNull('number')->whereLike('number', "%{$term}%");
    }

    /** Première demande refusée par l'OIC : une nouvelle demande est possible. */
    public function isRefused(): bool
    {
        return $this->status === ShipperCardStatus::Refused;
    }

    /** Carte émise au moins une fois : numéro, QR code et dates sont écrits. */
    public function isIssued(): bool
    {
        return $this->qr_token !== null && $this->status !== ShipperCardStatus::Pending;
    }

    /** Une demande (première carte ou renouvellement) attend l'OIC. */
    public function hasOpenRequest(): bool
    {
        return $this->requested_at !== null;
    }

    /** Valable aujourd'hui : en cours de validité et échéance non passée. */
    public function isValid(): bool
    {
        return $this->status->isCurrent() && $this->expires_at !== null && $this->expires_at->isFuture();
    }

    /** PDF fourni : carte en cours de validité. */
    public function hasDocument(): bool
    {
        return $this->isIssued() && $this->status->isCurrent();
    }

    /** Jours d'Abidjan avant l'échéance (négatif après), ou null avant l'émission. */
    public function daysLeft(): ?int
    {
        if ($this->expires_at === null) {
            return null;
        }

        $timezone = config('portail.timezone');

        return (int) CarbonImmutable::now($timezone)->startOfDay()
            ->diffInDays($this->expires_at->clone()->tz($timezone)->startOfDay(), false);
    }

    /** Fin du jour donné (AAAA-MM-JJ), heure d'Abidjan : une carte est valable tout le jour de son échéance. */
    public static function endOfDay(string|CarbonImmutable $date): CarbonImmutable
    {
        return ($date instanceof CarbonImmutable ? $date : CarbonImmutable::parse($date, config('portail.timezone')))
            ->tz(config('portail.timezone'))->endOfDay()->startOfSecond();
    }

    public function verificationUrl(): ?string
    {
        return $this->qr_token === null ? null : PortailUrl::to('verifier/carte/'.$this->qr_token, 'fr');
    }

    // --- Paiement (App\Models\Contracts\Payable) ---

    public function amountDue(): ?int
    {
        return $this->hasOpenRequest() && $this->amount_xof > 0 && $this->status !== ShipperCardStatus::Suspended
            ? $this->amount_xof
            : null;
    }

    /** Un paiement confirmé par demande : la clé porte la date de la demande en cours. */
    public function paidKey(): string
    {
        return $this->getMorphClass().':'.$this->getKey().':'.($this->requested_at?->getTimestamp() ?? 0);
    }

    public function hasConfirmedPayment(): bool
    {
        return $this->hasOpenRequest()
            && Payment::query()->where(['paid_key' => $this->paidKey(), 'status' => PaymentStatus::Paid])->exists();
    }

    /** Dernier paiement de la demande en cours, ou null. */
    public function requestPayment(): ?Payment
    {
        return $this->hasOpenRequest()
            ? $this->payments()->where('created_at', '>=', $this->requested_at)->latest('id')->first()
            : null;
    }

    /** Le statut ne change pas : l'OIC émet ou renouvelle ensuite. Les agents sont prévenus. */
    public function paymentConfirmed(Payment $payment): void
    {
        ShipperCardChanged::dispatch($this, ShipperCardChanged::PAID);
    }
}

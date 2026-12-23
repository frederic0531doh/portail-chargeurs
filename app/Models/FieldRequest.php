<?php

namespace App\Models;

use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Enums\PaymentStatus;
use App\Models\Concerns\HasReference;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\PaidOnce;
use App\Models\Contracts\Payable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Demande de terrain : parc, entrepôt réel sous douane, transit ou escorte (docs/portail/domaine.md, « Règles des services de terrain »). */
#[Fillable(['client_uuid', 'type', 'requested_for', 'details'])]
class FieldRequest extends Model implements Payable
{
    use HasFactory, HasReference, HasStatus, HasUuid, PaidOnce, SoftDeletes;

    /** Envoyées et pas encore closes : confiables à un agent. */
    public const OPEN = [FieldRequestStatus::Submitted, FieldRequestStatus::InReview, FieldRequestStatus::Confirmed];

    /** Champs texte de `details` cherchés par la recherche (jamais les immatriculations). */
    private const SEARCHED_DETAILS = ['goods', 'from', 'to', 'from_location', 'to_warehouse', 'declaration_number'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'type' => FieldRequestType::class,
            'status' => FieldRequestStatus::class,
            'requested_for' => 'datetime',
            'details' => 'array',
            'confirmed_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<BscRequest, $this> */
    public function bscRequest(): BelongsTo
    {
        return $this->belongsTo(BscRequest::class);
    }

    /** @return BelongsTo<DutDocument, $this> */
    public function dutDocument(): BelongsTo
    {
        return $this->belongsTo(DutDocument::class);
    }

    /** @return BelongsTo<Convoy, $this> */
    public function convoy(): BelongsTo
    {
        return $this->belongsTo(Convoy::class);
    }

    /** @return HasMany<ParkingStay, $this> */
    public function parkingStays(): HasMany
    {
        return $this->hasMany(ParkingStay::class);
    }

    /** @return HasOne<EscortMission, $this> */
    public function escortMission(): HasOne
    {
        return $this->hasOne(EscortMission::class);
    }

    /** @return HasMany<WarehouseLot, $this> */
    public function warehouseLots(): HasMany
    {
        return $this->hasMany(WarehouseLot::class);
    }

    /** @return MorphMany<Payment, $this> */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    /** @return MorphOne<Payment, $this> */
    public function latestPayment(): MorphOne
    {
        return $this->morphOne(Payment::class, 'payable')->latestOfMany();
    }

    public function referencePrefix(): string
    {
        return $this->type->referencePrefix();
    }

    /** Seul un brouillon se modifie. */
    public function isEditable(): bool
    {
        return $this->status === FieldRequestStatus::Draft;
    }

    /** Jour souhaité commencé (heure d'Abidjan) : une demande envoyée ne s'annule plus (règle prudente, à confirmer). */
    public function isPastDue(): bool
    {
        return $this->requested_for !== null
            && $this->requested_for->clone()->tz(config('portail.timezone'))->startOfDay()->isPast();
    }

    /** Un paiement est confirmé. Lit la relation `payments` si elle est chargée. */
    public function isPaid(): bool
    {
        return $this->relationLoaded('payments')
            ? $this->payments->contains('status', PaymentStatus::Paid)
            : $this->payments()->where('status', PaymentStatus::Paid)->exists();
    }

    /** Parc choisi (demande de parc), lu dans `details.parking_id` ; chargé une fois, ou par loadParkings(). */
    public function chosenParking(): ?Parking
    {
        if (! $this->relationLoaded('chosenParking')) {
            $id = $this->details['parking_id'] ?? null;
            $this->setRelation('chosenParking', $id === null ? null : Parking::query()->withTrashed()->find($id));
        }

        return $this->getRelation('chosenParking');
    }

    /**
     * Charge en une requête les parcs choisis d'une liste de demandes.
     *
     * @param  iterable<self>  $requests
     */
    public static function loadParkings(iterable $requests): void
    {
        $requests = collect($requests);
        $ids = $requests->map(fn (self $request) => $request->details['parking_id'] ?? null)->filter()->unique()->values();
        $parkings = $ids->isEmpty() ? collect() : Parking::query()->withTrashed()->whereKey($ids)->get()->keyBy('id');

        $requests->each(fn (self $request) => $request->setRelation('chosenParking', $parkings->get($request->details['parking_id'] ?? 0)));
    }

    /**
     * Référence ou texte de la demande (marchandise, trajet, déclaration, entrepôt).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $term = trim(str_replace(['\\', '%', '_'], '', $term));

        $query->where(function (Builder $query) use ($term) {
            $query->orWhereLike('reference', "%{$term}%");

            foreach (self::SEARCHED_DETAILS as $key) {
                $query->orWhereLike("details->{$key}", "%{$term}%");
            }
        });
    }

    /** Montant fixé par l'OIC à la confirmation, payable tant que la demande est confirmée ou réalisée. */
    public function amountDue(): ?int
    {
        return in_array($this->status, [FieldRequestStatus::Confirmed, FieldRequestStatus::Done], true) && $this->amount_xof > 0
            ? (int) $this->amount_xof
            : null;
    }

    /** Le paiement ne change pas le statut (règle prudente, à confirmer) : il reste visible dans `payments`. */
    public function paymentConfirmed(Payment $payment): void {}
}

<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\SeminarRegistrationStatus;
use App\Events\SeminarRegistrationChanged;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\PaidOnce;
use App\Models\Contracts\Payable;
use App\Support\Files\PrivateFile;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Inscription d'un participant à une session, au nom d'une structure (docs/portail/domaine.md, « Règles des
 * séminaires »). Nom, e-mail et téléphone du participant n'entrent jamais dans le journal.
 */
#[Fillable(['participant_name', 'participant_email', 'participant_phone'])]
class SeminarRegistration extends Model implements Payable
{
    use HasFactory, HasStatus, HasUuid, PaidOnce, SoftDeletes;

    /** Statuts qui occupent une place de la session. */
    public const HOLDING_SEAT = [SeminarRegistrationStatus::Pending, SeminarRegistrationStatus::Confirmed, SeminarRegistrationStatus::Attended];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'status' => SeminarRegistrationStatus::class,
            'amount_xof' => 'integer',
            'confirmed_at' => 'datetime',
            'attended_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<SeminarSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(SeminarSession::class, 'seminar_session_id')->withTrashed();
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Personne qui a fait l'inscription. */
    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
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

    /** L'attestation est prévue : participant présent. */
    public function deservesCertificate(): bool
    {
        return $this->status === SeminarRegistrationStatus::Attended;
    }

    /** L'attestation est prête à télécharger. */
    public function hasCertificate(): bool
    {
        return $this->deservesCertificate() && PrivateFile::exists($this->certificate_path);
    }

    // --- Paiement (App\Models\Contracts\Payable) ---

    /** Paiement confirmé : lu dans les paiements chargés (listes de l'API), sinon en base. */
    public function hasConfirmedPayment(): bool
    {
        return $this->relationLoaded('payments')
            ? $this->payments->contains(fn (Payment $payment) => $payment->status === PaymentStatus::Paid)
            : $this->payments()->where('status', PaymentStatus::Paid)->exists();
    }

    /** Montant fixé à l'inscription, dû tant qu'elle attend : null si rien n'est à payer en ligne. */
    public function amountDue(): ?int
    {
        return $this->status === SeminarRegistrationStatus::Pending && $this->amount_xof > 0 ? $this->amount_xof : null;
    }

    /** Le paiement confirmé confirme l'inscription (système), dans la transaction du paiement. */
    public function paymentConfirmed(Payment $payment): void
    {
        $this->transitionTo(SeminarRegistrationStatus::Confirmed, attributes: ['confirmed_at' => now()]);
        SeminarRegistrationChanged::dispatch($this, SeminarRegistrationChanged::CONFIRMED);
    }
}

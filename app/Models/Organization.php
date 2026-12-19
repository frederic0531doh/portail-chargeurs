<?php

namespace App\Models;

use App\Enums\OrganizationRole;
use App\Enums\ShipperProfile;
use App\Enums\VerificationStatus;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Structure du chargeur : toutes ses données y sont rattachées. */
#[Fillable(['legal_name', 'profile', 'ncc', 'rccm', 'address', 'city', 'phone', 'email'])]
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory, HasStatus, HasUuid;

    protected $attributes = ['verification_status' => 'pending'];

    protected function casts(): array
    {
        return [
            'profile' => ShipperProfile::class,
            'verification_status' => VerificationStatus::class,
            'verified_at' => 'datetime',
        ];
    }

    public function statusColumn(): string
    {
        return 'verification_status';
    }

    public function isVerified(): bool
    {
        return $this->verification_status === VerificationStatus::Verified;
    }

    /** NCC comparé sans espaces ni différence de casse (colonne unique). */
    public static function normalizeNcc(string $ncc): string
    {
        return Str::upper(preg_replace('/\s+/u', '', $ncc));
    }

    /** @return Attribute<string, string> */
    protected function ncc(): Attribute
    {
        return Attribute::set(fn (string $value) => self::normalizeNcc($value));
    }

    /**
     * Membres ayant accepté leur invitation.
     *
     * @return BelongsToMany<User, $this, OrganizationUser, 'membership'>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->using(OrganizationUser::class)->as('membership')
            ->withPivot('role', 'invited_at', 'accepted_at')->withTimestamps()
            ->wherePivotNotNull('accepted_at');
    }

    /** @return BelongsToMany<User, $this, OrganizationUser, 'membership'> */
    public function owners(): BelongsToMany
    {
        return $this->members()->wherePivot('role', OrganizationRole::Owner->value);
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** @return HasMany<OrganizationDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(OrganizationDocument::class);
    }

    /** @return HasMany<BscRequest, $this> */
    public function bscRequests(): HasMany
    {
        return $this->hasMany(BscRequest::class);
    }

    /** @return HasMany<DutDocument, $this> */
    public function dutDocuments(): HasMany
    {
        return $this->hasMany(DutDocument::class);
    }

    /** @return HasMany<FreightOffer, $this> */
    public function freightOffers(): HasMany
    {
        return $this->hasMany(FreightOffer::class);
    }

    /** @return HasMany<FreightCapacity, $this> */
    public function freightCapacities(): HasMany
    {
        return $this->hasMany(FreightCapacity::class);
    }

    /** @return HasMany<Vehicle, $this> */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /** @return HasMany<Convoy, $this> */
    public function convoys(): HasMany
    {
        return $this->hasMany(Convoy::class);
    }

    /** @return HasMany<FieldRequest, $this> */
    public function fieldRequests(): HasMany
    {
        return $this->hasMany(FieldRequest::class);
    }

    /** @return HasMany<ShipperCard, $this> */
    public function shipperCards(): HasMany
    {
        return $this->hasMany(ShipperCard::class);
    }

    /** @return HasMany<SeminarRegistration, $this> */
    public function seminarRegistrations(): HasMany
    {
        return $this->hasMany(SeminarRegistration::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }
}

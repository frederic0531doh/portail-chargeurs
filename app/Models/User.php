<?php

namespace App\Models;

use App\Actions\Account\SendEmailVerification;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole as Role;
use App\Enums\UserType;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\LogsActivity;
use App\Notifications\Account\ResetPasswordLink;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/** Chargeur ou agent OIC : un seul modèle pour le web, l'API et l'administration. */
#[Fillable(['name', 'email', 'phone', 'password', 'locale'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuid, LogsActivity, Notifiable, TwoFactorAuthenticatable;

    protected $attributes = ['type' => 'shipper', 'locale' => 'fr', 'is_active' => true];

    protected function casts(): array
    {
        return [
            'type' => UserType::class,
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /** @return Attribute<string, string> */
    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value) => Str::lower(trim($value)));
    }

    public function isShipper(): bool
    {
        return $this->type === UserType::Shipper;
    }

    public function isStaff(): bool
    {
        return $this->type === UserType::Staff;
    }

    /** Agent créé par un super administrateur, qui n'a pas encore choisi son mot de passe par le lien reçu. */
    public function isAwaitingActivation(): bool
    {
        return $this->isStaff() && $this->email_verified_at === null;
    }

    /**
     * Empreinte du nom, du téléphone et des rôles d'un agent. La page de modification la transmet avec l'envoi, pour ne
     * pas écraser un changement fait entre-temps (UpdateStaffMember).
     */
    public function staffFingerprint(): string
    {
        $roles = $this->staffRoles->map(fn (StaffRole $assigned) => $assigned->role->value)->sort()->values()->all();

        return hash('sha256', (string) json_encode([$this->name, $this->phone, $roles]));
    }

    /** @return HasMany<StaffRole, $this> */
    public function staffRoles(): HasMany
    {
        return $this->hasMany(StaffRole::class);
    }

    /** Agent actif ayant l'un de ces rôles. Le super administrateur les a tous. */
    public function hasStaffRole(Role ...$roles): bool
    {
        return $this->isStaff() && $this->is_active
            && $this->staffRoles->contains(fn (StaffRole $assigned) => in_array($assigned->role, [Role::SuperAdmin, ...$roles], true));
    }

    /**
     * Structures dont l'utilisateur est membre (invitation acceptée).
     *
     * @return BelongsToMany<Organization, $this, OrganizationUser, 'membership'>
     */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)->using(OrganizationUser::class)->as('membership')
            ->withPivot('role', 'invited_at', 'accepted_at')->withTimestamps()
            ->wherePivotNotNull('accepted_at')->orderByPivot('id');
    }

    /**
     * Structure active : celle choisie (SwitchOrganization), sinon la première rejointe. Seule source pour le web et
     * l'API ; un choix dont la personne n'est plus membre est ignoré.
     */
    public function currentOrganization(): ?Organization
    {
        return $this->organizations->find($this->current_organization_id) ?? $this->organizations->first();
    }

    /** Rôle dans une structure (la structure active par défaut), ou null s'il n'en est pas membre. */
    public function organizationRole(?Organization $organization = null): ?OrganizationRole
    {
        $organization ??= $this->currentOrganization();

        return $organization ? $this->organizations->find($organization->getKey())?->membership->role : null;
    }

    /** @return HasMany<Device, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function preferredLocale(): string
    {
        return $this->locale;
    }

    /**
     * Sans effet si l'adresse a été corrigée entre-temps (CorrectUnverifiedEmail) : une vérification en cours pour
     * l'ancienne adresse ne valide jamais la nouvelle.
     */
    public function markEmailAsVerified(): bool
    {
        $verifiedAt = $this->freshTimestamp();
        $marked = static::query()->whereKey($this->getKey())->where('email', $this->email)
            ->update(['email_verified_at' => $verifiedAt]) === 1;

        if ($marked) {
            $this->forceFill(['email_verified_at' => $verifiedAt])->syncOriginalAttribute('email_verified_at');
        }

        return $marked;
    }

    public function sendEmailVerificationNotification(): void
    {
        app(SendEmailVerification::class)->handle($this);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordLink($token));
    }
}

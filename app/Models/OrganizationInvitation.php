<?php

namespace App\Models;

use App\Enums\OrganizationInvitationStatus;
use App\Enums\OrganizationRole;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Invitation d'un membre, liée à une adresse e-mail. Seule l'empreinte du jeton est conservée. */
#[Hidden(['token_hash'])]
class OrganizationInvitation extends Model
{
    use HasFactory, HasUuid, MassPrunable;

    protected function casts(): array
    {
        return [
            'role' => OrganizationRole::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Invitation utilisable avec ce jeton. Null s'il est inconnu, expiré, annulé ou déjà utilisé, sans distinction. */
    public static function findOpen(string $token): ?self
    {
        $invitation = static::query()->with('organization')->where('token_hash', self::hashToken($token))->first();

        return $invitation?->status() === OrganizationInvitationStatus::Pending ? $invitation : null;
    }

    public function status(): OrganizationInvitationStatus
    {
        return match (true) {
            $this->accepted_at !== null => OrganizationInvitationStatus::Accepted,
            $this->cancelled_at !== null => OrganizationInvitationStatus::Cancelled,
            $this->expires_at->isPast() => OrganizationInvitationStatus::Expired,
            default => OrganizationInvitationStatus::Pending,
        };
    }

    /** L'adresse a déjà un compte : à ne montrer qu'à la personne qui détient le jeton, jamais à l'inviteur. */
    public function hasAccount(): bool
    {
        return User::query()->where('email', $this->email)->exists();
    }

    /**
     * Ni acceptée ni annulée, même expirée.
     *
     * @param  Builder<self>  $query
     */
    public function scopeUnanswered(Builder $query): void
    {
        $query->whereNull('accepted_at')->whereNull('cancelled_at');
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /** L'adresse d'une personne invitée n'est pas gardée après la fin de l'invitation. */
    public function prunable(): Builder
    {
        $limit = now()->subDays(config('portail.organization.invitation_retention_days'));

        return static::query()->where('accepted_at', '<', $limit)->orWhere('cancelled_at', '<', $limit)->orWhere('expires_at', '<', $limit);
    }
}

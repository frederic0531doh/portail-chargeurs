<?php

namespace App\Actions\Organization\Concerns;

use App\Exceptions\ActionRefused;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Notifications\Organization\MemberInvited;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

trait SendsInvitation
{
    use LocksOrganization;

    /** Nouveau jeton, qui remplace le précédent, envoyé par e-mail seulement : jamais rendu à l'inviteur. */
    private function send(OrganizationInvitation $invitation): void
    {
        $this->throttle($invitation->organization, $invitation->email);
        $token = Str::random(64);

        $invitation->forceFill([
            'token_hash' => OrganizationInvitation::hashToken($token),
            'expires_at' => now()->addDays(config('portail.organization.invitation_ttl_days')),
            'locale' => app()->getLocale(),
        ])->save();

        Notification::route('mail', $invitation->email)
            ->notify((new MemberInvited($invitation->withoutRelations(), $token))->locale($invitation->locale));
    }

    private function throttle(Organization $organization, string $email): void
    {
        $key = 'invitations:'.$organization->getKey();
        $limits = [
            $key => [config('portail.organization.invitations_per_hour'), 3600],
            $key.':'.hash_hmac('sha256', $email, config('app.key')) => [config('portail.organization.invitations_per_address_per_day'), 86400],
        ];

        foreach ($limits as $name => [$max]) {
            if (RateLimiter::tooManyAttempts($name, $max)) {
                throw ActionRefused::because('organization.too_many_invitations', status: 429, retryAfter: max(1, RateLimiter::availableIn($name)));
            }
        }

        foreach ($limits as $name => [, $seconds]) {
            RateLimiter::hit($name, $seconds);
        }
    }
}

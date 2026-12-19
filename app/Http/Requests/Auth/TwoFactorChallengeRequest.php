<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Laravel\Fortify\Contracts\FailedTwoFactorLoginResponse;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest;

/**
 * Seconde étape de connexion. Si la double authentification a été retirée entre-temps (réinitialisation par un
 * super administrateur), l'étape n'a plus d'objet : il faut se reconnecter.
 */
class TwoFactorChallengeRequest extends TwoFactorLoginRequest
{
    public function hasChallengedUser(): bool
    {
        if (! parent::hasChallengedUser()) {
            return false;
        }

        $user = $this->challengedUser ?? User::query()->find($this->session()->get('login.id'));

        return (bool) $user?->hasEnabledTwoFactorAuthentication();
    }

    public function challengedUser(): User
    {
        $user = parent::challengedUser();

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            $this->session()->forget(['login.id', 'login.remember']);

            throw new HttpResponseException(app(FailedTwoFactorLoginResponse::class)->toResponse($this));
        }

        return $user;
    }
}

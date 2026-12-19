<?php

namespace App\Http\Middleware\Concerns;

use App\Exceptions\PortailException;
use App\Models\User;
use App\Support\PortailUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

trait RejectsDisabledAccounts
{
    /** Un compte désactivé perd aussitôt sa session web et revient à sa page de connexion. (Ses jetons d'API sont déjà refusés par Sanctum.) */
    private function rejectDisabled(Request $request, User $user): ?Response
    {
        if ($user->is_active) {
            return null;
        }

        if (! $request->hasSession()) {
            throw new PortailException(403, 'auth.account_disabled', __('domain.account_disabled'));
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($user->isStaff() ? PortailUrl::admin($request, 'connexion') : route('login'))->with('error', __('domain.account_disabled'));
    }
}

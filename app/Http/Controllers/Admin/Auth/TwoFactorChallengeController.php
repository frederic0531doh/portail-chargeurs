<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest;

/** Page `two-factor.login`, affichée par Fortify après un mot de passe correct. */
class TwoFactorChallengeController extends Controller
{
    public function __invoke(TwoFactorLoginRequest $request): View|RedirectResponse
    {
        if (! $request->hasChallengedUser()) {
            return redirect()->route('admin.login')->with('error', 'Votre session a expiré. Connectez-vous de nouveau.');
        }

        // Un agent passe par /admin : sa connexion est journalisée sur le canal « Administration ».
        $staff = $request->challengedUser()->isStaff();

        return view('admin.auth.two-factor-challenge', [
            'action' => route($staff ? 'admin.two-factor.login.store' : 'two-factor.login.store'),
            'loginUrl' => route($staff ? 'admin.login' : 'login'),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Fortify\Fortify;

/** Activation de la double authentification, puis codes de secours. Les envois vont aux routes Fortify. */
class TwoFactorSetupController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $confirmed = $user->hasEnabledTwoFactorAuthentication();
        $pending = ! $confirmed && $user->two_factor_secret !== null;

        // Les codes ne sont montrés qu'une fois : après la confirmation ou un renouvellement.
        $showCodes = $confirmed && in_array($request->session()->get('status'), [
            Fortify::TWO_FACTOR_AUTHENTICATION_CONFIRMED,
            Fortify::RECOVERY_CODES_GENERATED,
        ], true);

        return response()->view('admin.auth.two-factor-setup', [
            'confirmed' => $confirmed,
            'qrCode' => $pending ? $user->twoFactorQrCodeSvg() : null,
            'secretKey' => $pending ? Fortify::currentEncrypter()->decrypt($user->two_factor_secret) : null,
            'recoveryCodes' => $showCodes ? $user->recoveryCodes() : [],
        ])->header('Cache-Control', 'no-store, private');
    }
}

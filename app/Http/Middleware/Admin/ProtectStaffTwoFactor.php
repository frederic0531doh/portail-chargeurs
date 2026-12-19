<?php

namespace App\Http\Middleware\Admin;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Routes Fortify (config/fortify.php) : la double authentification est obligatoire pour un agent OIC.
 * Avant sa confirmation, il ne peut que l'activer ou se déconnecter. Ensuite, il ne peut ni la retirer, ni
 * remplacer sa clé, ni la relire. Sans effet pour les chargeurs et les invités.
 */
class ProtectStaffTwoFactor
{
    private const SETUP_ROUTES = [
        'logout',
        'password.confirm.store',
        'password.confirmation',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.qr-code',
        'two-factor.secret-key',
        'two-factor.recovery-codes',
        'two-factor.regenerate-recovery-codes',
    ];

    private const LOCKED_ROUTES = [
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.disable',
        'two-factor.qr-code',
        'two-factor.secret-key',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user?->isStaff()) {
            return $next($request);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            abort_if($request->routeIs(self::LOCKED_ROUTES), 403, 'La double authentification est obligatoire pour les agents de l’OIC.');

            return $next($request);
        }

        if ($request->routeIs(self::SETUP_ROUTES)) {
            return $next($request);
        }

        abort_if($request->expectsJson(), 403, 'Activez la double authentification pour continuer.');

        return redirect()->route('admin.two-factor.setup');
    }
}

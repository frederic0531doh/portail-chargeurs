<?php

namespace App\Http\Middleware\Admin;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Un agent sans double authentification confirmée n'atteint que la page d'activation. Après `staff`. */
class EnsureTwoFactorConfirmed
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()->hasEnabledTwoFactorAuthentication()) {
            return $next($request);
        }

        abort_if($request->expectsJson(), 403, 'Activez la double authentification pour continuer.');

        return redirect()->route('admin.two-factor.setup');
    }
}

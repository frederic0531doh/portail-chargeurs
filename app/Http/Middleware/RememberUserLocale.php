<?php

namespace App\Http\Middleware;

use App\Actions\Account\UpdateProfile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Bascule FR | EN (`locale.switch`) : enregistre le choix dans `users.locale` (e-mails, notifications). */
class RememberUserLocale
{
    public function __construct(private UpdateProfile $updateProfile) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->routeIs('locale.switch') && $request->user()) {
            $this->updateProfile->handle($request->user(), ['locale' => $request->route('locale')]);
        }

        return $response;
    }
}

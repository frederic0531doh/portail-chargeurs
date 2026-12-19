<?php

namespace App\Http\Middleware\Api;

use App\Exceptions\PortailException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->hasVerifiedEmail()) {
            throw new PortailException(403, 'auth.unverified', __('domain.email_unverified'));
        }

        return $next($request);
    }
}

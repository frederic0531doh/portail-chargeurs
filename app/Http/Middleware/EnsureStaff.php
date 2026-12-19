<?php

namespace App\Http\Middleware;

use App\Exceptions\PortailException;
use App\Http\Middleware\Concerns\RejectsDisabledAccounts;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/** Alias `staff` : agent OIC actif ayant au moins un rôle (gate `access-admin`). Après `auth`. */
class EnsureStaff
{
    use RejectsDisabledAccounts;

    public function handle(Request $request, Closure $next): Response
    {
        if ($response = $this->rejectDisabled($request, $request->user())) {
            return $response;
        }

        if (Gate::denies('access-admin')) {
            throw new PortailException(403, 'auth.staff_only', __('domain.staff_only'));
        }

        return $next($request);
    }
}

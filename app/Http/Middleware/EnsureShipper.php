<?php

namespace App\Http\Middleware;

use App\Exceptions\PortailException;
use App\Http\Middleware\Concerns\RejectsDisabledAccounts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Alias `shipper` : compte chargeur actif, rattaché à une structure. Après `auth`. */
class EnsureShipper
{
    use RejectsDisabledAccounts;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($response = $this->rejectDisabled($request, $user)) {
            return $response;
        }

        if (! $user->isShipper()) {
            throw new PortailException(403, 'auth.shipper_only', __('domain.shipper_only'));
        }

        if (! $user->currentOrganization()) {
            throw new PortailException(403, 'auth.organization_required', __('domain.organization_required'));
        }

        return $next($request);
    }
}

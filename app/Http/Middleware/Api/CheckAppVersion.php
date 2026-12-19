<?php

namespace App\Http\Middleware\Api;

use App\Exceptions\PortailException;
use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `X-App-Version` inférieure à `settings.mobile_min_version` : 426 avec l'adresse de mise à jour.
 * Sans en-tête (documentation, partenaires), rien n'est contrôlé.
 */
class CheckAppVersion
{
    public function handle(Request $request, Closure $next): Response
    {
        $minimum = Setting::get('mobile_min_version');
        $version = $request->header('X-App-Version');

        if ($minimum !== null && $version !== null && version_compare($version, $minimum, '<')) {
            $urls = Setting::get('mobile_update_urls');

            throw new PortailException(426, 'app.update_required', __('api.update_required'), extra: [
                'min_version' => $minimum,
                'update_url' => $urls[strtolower((string) $request->header('X-App-Platform'))] ?? null,
            ]);
        }

        return $next($request);
    }
}

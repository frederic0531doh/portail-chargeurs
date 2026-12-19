<?php

namespace App\Http\Middleware\Api;

use App\Exceptions\PortailException;
use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Mode maintenance réglé dans les paramètres (`settings.maintenance`). `/config` reste accessible. */
class CheckMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        $maintenance = Setting::get('maintenance');

        if ($maintenance['enabled']) {
            throw new PortailException(
                503,
                'maintenance',
                $maintenance['message_'.app()->getLocale()] ?? $maintenance['message_fr'] ?? __('api.maintenance'),
                ['Retry-After' => (int) $maintenance['retry_after']],
            );
        }

        return $next($request);
    }
}

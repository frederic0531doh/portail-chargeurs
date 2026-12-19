<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Account\RegisterShipper;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;

class ConfigController extends Controller
{
    /**
     * Version minimale, liens utiles, version des conditions d'utilisation, inscriptions ouvertes ou non, maintenance. Toujours accessible. `null` : valeur pas encore fournie par l'OIC.
     *
     * @unauthenticated
     */
    public function __invoke(): JsonResponse
    {
        $maintenance = Setting::get('maintenance');

        return response()->json(['data' => [
            'mobile' => [
                'min_version' => Setting::get('mobile_min_version'),
                'update_urls' => Setting::get('mobile_update_urls'),
            ],
            'maintenance' => [
                'enabled' => (bool) $maintenance['enabled'],
                'message' => $maintenance['message_'.app()->getLocale()] ?? $maintenance['message_fr'],
                'retry_after' => $maintenance['enabled'] ? (int) $maintenance['retry_after'] : null,
            ],
            'contact' => Setting::get('contact'),
            'links' => Setting::get('links'),
            'terms_version' => Setting::get('terms_version'),
            'registration_open' => RegisterShipper::isOpen(),
            'locales' => config('portail.locales'),
            'timezone' => config('portail.timezone'),
        ]]);
    }
}

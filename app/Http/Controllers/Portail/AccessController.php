<?php

namespace App\Http\Controllers\Portail;

use App\Actions\Account\RegisterShipper;
use App\Enums\ShipperProfile;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\PortailUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Pages d'accès au compte. Les envois sont traités par Fortify (config/fortify.php). */
class AccessController extends Controller
{
    public function register(): View
    {
        return view('portail.auth.register', [
            'open' => RegisterShipper::isOpen(),
            'profiles' => ShipperProfile::options(),
            'termsUrl' => Setting::isProvided('links.terms') ? Setting::get('links.terms') : null,
            'contact' => Setting::get('contact'),
        ]);
    }

    /** Page commune aux chargeurs et aux agents de l'OIC. Un compte inconnu et un lien périmé donnent le même écran. */
    public function resetPassword(Request $request, string $token): Response
    {
        $email = $request->query('email');
        $broker = Password::broker(config('fortify.passwords'));
        $user = is_string($email) ? $broker->getUser(['email' => Str::lower($email)]) : null;

        return response()
            ->view('portail.auth.reset-password', [
                'valid' => $user !== null && $broker->tokenExists($user, $token),
                'token' => $token,
                'email' => $email,
            ])
            // Le jeton est dans l'adresse : jamais transmis à un autre site ni gardé en cache.
            ->withHeaders(['Referrer-Policy' => 'same-origin', 'Cache-Control' => 'no-store, private']);
    }

    public function verificationNotice(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect($user->isStaff() ? PortailUrl::admin($request) : route('app.dashboard'));
        }

        return view('portail.auth.verify-email', [
            'user' => $user,
            'organization' => $user->currentOrganization(),
            'contact' => Setting::get('contact'),
        ]);
    }
}

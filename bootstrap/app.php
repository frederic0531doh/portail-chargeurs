<?php

use App\Exceptions\ActionRefused;
use App\Exceptions\ApiErrorRenderer;
use App\Exceptions\EmailCorrectionRefused;
use App\Exceptions\InvalidTransition;
use App\Exceptions\PortailException;
use App\Exceptions\RegistrationClosed;
use App\Http\Middleware\Api\AuthenticateTelemetryClient;
use App\Http\Middleware\Api\CheckActiveOrganization;
use App\Http\Middleware\Api\CheckAppVersion;
use App\Http\Middleware\Api\CheckMaintenance;
use App\Http\Middleware\Api\EnsureEmailIsVerified;
use App\Http\Middleware\Api\Idempotent;
use App\Http\Middleware\Api\SetApiLocale;
use App\Http\Middleware\EnsureShipper;
use App\Http\Middleware\EnsureStaff;
use App\Http\Middleware\KeepAddressPrivate;
use App\Http\Middleware\LocalizePortail;
use App\Http\Middleware\RememberUserLocale;
use App\Support\Organization\ActiveOrganization;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [__DIR__.'/../routes/web.php', __DIR__.'/../routes/admin.php'],
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Portail web : préfixe de langue /en, traité avant le routage.
        $middleware->append(LocalizePortail::class);
        $middleware->append(SetApiLocale::class);
        $middleware->web(append: [RememberUserLocale::class]);
        // Avant la session et les limites de débit : ses en-têtes valent aussi pour les réponses 419 et 429.
        $middleware->prependToPriorityList(before: EncryptCookies::class, prepend: KeepAddressPrivate::class);
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->isStaff() ? '/admin' : route('app.dashboard'));
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route($request->is('admin', 'admin/*') ? 'admin.login' : 'login'));

        $middleware->api(prepend: [CheckMaintenance::class, CheckAppVersion::class], append: ['throttle:api']);

        $middleware->alias([
            'shipper' => EnsureShipper::class,
            'active.organization' => CheckActiveOrganization::class,
            'staff' => EnsureStaff::class,
            'abilities' => CheckAbilities::class,
            'api.verified' => EnsureEmailIsVerified::class,
            'idempotent' => Idempotent::class,
            'telemetry' => AuthenticateTelemetryClient::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*')) {
                return (new ApiErrorRenderer)($e);
            }

            // Portail et administration : retour à la page précédente avec un message.
            if (($e instanceof InvalidTransition || $e instanceof ActionRefused) && ! $request->expectsJson()) {
                $response = back()->with('error', $e->getMessage());

                // La saisie est gardée, sauf la structure affichée : la page rouverte porte la nouvelle.
                return $e->errorCode === ActiveOrganization::REFUSED
                    ? $response->withInput($request->except(['organization', 'current_password', 'password', 'password_confirmation']))
                    : $response;
            }

            // Vers l'espace si l'e-mail est déjà vérifié : la page de vérification y renverrait en perdant le message.
            if ($e instanceof EmailCorrectionRefused && ! $request->expectsJson()) {
                return to_route($request->user()?->hasVerifiedEmail() ? 'app.dashboard' : 'verification.notice')
                    ->with('error', $e->getMessage())->withInput($request->only('email'));
            }

            // Lien de suivi d'un ticket invité expiré ou altéré : page qui explique comment en obtenir un nouveau.
            if ($e instanceof InvalidSignatureException && $request->routeIs('help.tickets.*')) {
                return response()->view('portail.help.ticket-expired', ['days' => config('portail.tickets.guest_link_days')], 403)
                    ->header('X-Robots-Tag', 'noindex, nofollow');
            }

            if ($e instanceof RegistrationClosed && ! $request->expectsJson()) {
                return to_route('register')->with('error', $e->getMessage())
                    ->withInput($request->except(['password', 'password_confirmation']));
            }

            return null;
        });

        $exceptions->dontReport(PortailException::class);
    })->create();

<?php

namespace App\Providers;

use App\Enums\StaffRole;
use App\Exceptions\ConnectorUnavailable;
use App\Http\Middleware\Api\CheckActiveOrganization;
use App\Models;
use App\Services\Guce\FakeGuceClient;
use App\Services\Guce\GuceClient;
use App\Services\Payment\FakePaymentGateway;
use App\Services\Payment\PaymentGateway;
use App\Services\Push\FakePushSender;
use App\Services\Push\PushSender;
use App\Support\Bsc\RequiredDocuments;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // FCM reporté : aucun push réel n'est envoyé.
        $this->app->singleton(PushSender::class, FakePushSender::class);

        // Aucun connecteur réel : le factice refuse la production, et un nom inconnu est traité comme un service absent.
        $this->app->singleton(PaymentGateway::class, fn () => match (config('portail.connectors.payment')) {
            FakePaymentGateway::NAME => new FakePaymentGateway,
            default => throw ConnectorUnavailable::for('payment'),
        });
        $this->app->singleton(GuceClient::class, fn () => match (config('portail.connectors.guce')) {
            'fake' => new FakeGuceClient,
            default => throw ConnectorUnavailable::for('guce'),
        });

        $this->app->scoped(RequiredDocuments::class); // lu une fois par requête ou par travail de la file
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        // Alias stockés dans les colonnes polymorphes (docs/portail/domaine.md).
        Relation::enforceMorphMap([
            'user' => Models\User::class,
            'organization' => Models\Organization::class,
            'organization_document' => Models\OrganizationDocument::class,
            'organization_invitation' => Models\OrganizationInvitation::class,
            'service' => Models\Service::class,
            'faq' => Models\Faq::class,
            'document' => Models\Document::class,
            'notice' => Models\Notice::class,
            'setting' => Models\Setting::class,
            'bsc_request' => Models\BscRequest::class,
            'bsc_document' => Models\BscDocument::class,
            'dut_document' => Models\DutDocument::class,
            'freight_offer' => Models\FreightOffer::class,
            'freight_capacity' => Models\FreightCapacity::class,
            'freight_proposal' => Models\FreightProposal::class,
            'vehicle' => Models\Vehicle::class,
            'convoy' => Models\Convoy::class,
            'checkpoint' => Models\Checkpoint::class,
            'parking' => Models\Parking::class,
            'field_request' => Models\FieldRequest::class,
            'escort_mission' => Models\EscortMission::class,
            'warehouse_lot' => Models\WarehouseLot::class,
            'shipper_card' => Models\ShipperCard::class,
            'seminar_session' => Models\SeminarSession::class,
            'seminar_registration' => Models\SeminarRegistration::class,
            'observatory_publication' => Models\ObservatoryPublication::class,
            'indicator' => Models\Indicator::class,
            'payment' => Models\Payment::class,
            'ticket' => Models\Ticket::class,
            'notification_broadcast' => Models\NotificationBroadcast::class,
            'api_client' => Models\ApiClient::class,
        ]);

        Password::defaults(fn () => Password::min(config('portail.auth.password_min_length'))->letters()->numbers());

        $this->configureGates();
        $this->configureApi();
    }

    private function configureGates(): void
    {
        Gate::define('access-admin', fn (Models\User $user) => $user->hasStaffRole(...StaffRole::cases()));
        // /docs/api et /docs/api.json, hors environnement local (RestrictedDocsAccess).
        Gate::define('viewApiDocs', fn (Models\User $user) => $user->hasStaffRole(StaffRole::SuperAdmin)
            && $user->hasEnabledTwoFactorAuthentication());
    }

    private function configureApi(): void
    {
        // Un compte désactivé, ou qui n'est pas un chargeur, perd aussitôt l'accès à l'API.
        Sanctum::authenticateAccessTokensUsing(fn (PersonalAccessToken $token, bool $isValid) => $isValid
            && $token->tokenable instanceof Models\User && $token->tokenable->is_active && $token->tokenable->isShipper());

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(config('portail.api.requests_per_minute'))
            ->by($request->user('sanctum')?->currentAccessToken()?->getKey() ?: $request->ip()));

        // Ingestion GPS : par jeton de client de télématique (empreinte), quel que soit l'ordre des middlewares.
        RateLimiter::for('telemetry', fn (Request $request) => Limit::perMinute(config('portail.convoys.telemetry_requests_per_minute'))
            ->by('telemetry:'.($request->bearerToken() ? hash('sha256', $request->bearerToken()) : $request->ip())));

        // Par adresse IP et par point d'accès ; à la connexion, limite aussi les essais répartis sur un même compte.
        RateLimiter::for('auth', function (Request $request) {
            $perMinute = config('portail.auth.attempts_per_minute');
            $limits = [Limit::perMinute($perMinute)->by($request->route()->getName().'|'.$request->ip())];

            if ($request->routeIs('api.v1.auth.login')) {
                $limits[] = Limit::perMinute($perMinute * 2)->by('account:'.hash('sha256', Str::lower((string) $request->string('login'))));
            }

            return $limits;
        });

        Scramble::configure()->withDocumentTransformers(
            fn (OpenApi $openApi) => $openApi->secure(SecurityScheme::http('bearer')),
        )->withOperationTransformers(function (Operation $operation, RouteInfo $info) {
            if (in_array('active.organization', $info->route->gatherMiddleware(), true)) {
                $operation->addParameters([
                    Parameter::make(CheckActiveOrganization::HEADER, 'header')->setSchema(Schema::fromType((new StringType)->format('uuid')))
                        ->description('Structure affichée par l’application ; 409 `organization.not_active` si elle n’est plus active.'),
                ]);
            }
        });
    }
}

<?php

use App\Actions\Account\RegisterShipper;
use App\Exceptions\RegistrationClosed;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    Http::preventStrayRequests();
    $this->withHeader('Accept-Language', 'fr');
    $this->form = [
        'legal_name' => 'Structure Test', 'profile' => 'importer', 'ncc' => 'FERME-1', 'rccm' => 'R1', 'name' => 'Awa Test',
        'phone' => '+225 00 00 00 00 00', 'email' => 'awa@example.com', 'password' => 'motdepasse2026', 'terms_accepted' => '1',
    ];
    $this->terms = function (?string $link, ?string $version) {
        Setting::put('links', ['terms' => $link]);
        Setting::put('terms_version', $version);
    };
    $this->production = fn () => $this->app->detectEnvironment(fn () => 'production');
    $this->api = fn (array $override = [], array $headers = []) => $this->postJson('/api/v1/auth/register', [...$this->form, 'device_name' => 'T', ...$override], ['Idempotency-Key' => (string) Str::uuid(), ...$headers]);
    // Hors de l'environnement « testing », la protection CSRF est active.
    $this->web = fn (array $override = [], string $prefix = '') => $this->withSession(['_token' => 'jeton'])
        ->post("http://localhost{$prefix}/inscription", [...$this->form, '_token' => 'jeton', ...$override]);
});

dataset('conditions incomplètes', [
    'rien' => [null, null],
    'lien seul' => ['https://exemple.test/conditions', null],
    'version seule' => [null, 'v-test'],
    'chaînes vides' => ['', '  '],
    'lien [à fournir]' => ['[à fournir]', 'v-test'],
    'version [à fournir]' => ['https://exemple.test/conditions', ' [À fournir] '],
]);

test('en production sans conditions complètes, les inscriptions sont fermées', function (?string $link, ?string $version) {
    ($this->terms)($link, $version);
    ($this->production)();

    expect(RegisterShipper::isOpen())->toBeFalse();
    $this->getJson('/api/v1/config')->assertOk()->assertJsonPath('data.registration_open', false);
    ($this->api)()->assertForbidden()->assertExactJson(['message' => __('domain.registration_closed', locale: 'fr'), 'code' => 'auth.registration_closed']);

    ($this->web)()->assertRedirect('http://localhost/inscription')->assertSessionHasNoErrors()
        ->assertSessionHas('error', __('domain.registration_closed', locale: 'fr'));

    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with('conditions incomplètes');

test('en production avec le lien et la version, les inscriptions sont ouvertes', function (bool $web) {
    ($this->terms)('https://exemple.test/conditions', 'v-test');
    ($this->production)();

    $this->getJson('/api/v1/config')->assertJsonPath('data.registration_open', true);
    $web ? ($this->web)()->assertSessionHasNoErrors()->assertSessionMissing('error') : ($this->api)()->assertCreated();

    expect(User::query()->sole()->terms_version)->toBe('v-test');
})->with(['web' => true, 'API' => false]);

test('hors production, les inscriptions restent ouvertes', function (string $environment) {
    $this->app->detectEnvironment(fn () => $environment);

    expect(RegisterShipper::isOpen())->toBeTrue();
    $this->getJson('/api/v1/config')->assertJsonPath('data.registration_open', true);
    ($this->api)()->assertCreated();
    ($this->web)(['email' => 'web@example.com', 'ncc' => 'FERME-2'])->assertSessionHasNoErrors();
    expect(User::query()->count())->toBe(2);
})->with(['local', 'testing']);

test('la réponse est la même pour un e-mail existant ou une saisie invalide', function () {
    User::factory()->create(['email' => 'pris@example.com']);
    ($this->production)();

    $expected = ($this->api)()->assertForbidden()->json();
    expect(($this->api)(['email' => 'pris@example.com'])->assertForbidden()->json())->toBe($expected)
        ->and(($this->api)(['email' => 'x', 'device_name' => null])->assertForbidden()->json())->toBe($expected);

    foreach (['pris@example.com', 'x'] as $email) {
        ($this->web)(['email' => $email])->assertSessionHasNoErrors()->assertSessionHas('error');
    }
});

test('le web conserve la saisie sans les mots de passe', function () {
    ($this->production)();
    ($this->web)(['password_confirmation' => 'motdepasse2026']);

    expect(session()->getOldInput())->toMatchArray(['email' => 'awa@example.com', 'legal_name' => 'Structure Test', 'ncc' => 'FERME-1'])
        ->not->toHaveKeys(['password'])->not->toHaveKeys(['password_confirmation']);
});

test('le message est traduit en anglais', function () {
    ($this->production)();
    $message = 'Registration is not open yet. If you already have an account, please sign in.';

    ($this->api)(headers: ['Accept-Language' => 'en'])->assertForbidden()->assertJsonPath('message', $message);
    ($this->web)(prefix: '/en')->assertRedirect('http://localhost/en/inscription')->assertSessionHas('error', $message);
});

test('l’action refuse aussi un appel direct', function () {
    ($this->production)();

    expect(fn () => app(RegisterShipper::class)->handle($this->form, 'fr'))->toThrow(RegistrationClosed::class)
        ->and(User::query()->count())->toBe(0);
});

test('la connexion et le mot de passe oublié restent ouverts', function () {
    User::factory()->inOrganization()->create(['email' => 'a@example.com']);
    ($this->production)();

    $this->postJson('/api/v1/auth/login', ['login' => 'a@example.com', 'password' => 'password', 'device_name' => 'T'])->assertOk();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'a@example.com'])->assertSuccessful();
    $this->withSession(['_token' => 'jeton'])->post('http://localhost/connexion', ['_token' => 'jeton', 'email' => 'a@example.com', 'password' => 'password'])->assertSessionHasNoErrors();
    $this->assertAuthenticated();
});

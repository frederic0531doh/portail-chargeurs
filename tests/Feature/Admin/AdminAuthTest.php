<?php

use App\Enums\ActivityChannel;
use App\Enums\StaffRole;
use App\Models\ActivityLog;
use App\Models\User;
use Database\Seeders\StaffSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

/** Agent dont la double authentification est confirmée. */
function confirmedAgent(StaffRole ...$roles): User
{
    $user = User::factory()->staff(...$roles)->create();
    $user->forceFill([
        'two_factor_secret' => Fortify::currentEncrypter()->encrypt(app(Google2FA::class)->generateSecretKey()),
        'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(['secours-un', 'secours-deux'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $user;
}

/** Code de l'application ; `$step` = 1 donne le suivant (un code déjà accepté est refusé). */
function authenticatorCode(User $user, int $step = 0): string
{
    $engine = app(Google2FA::class);

    return $engine->oathTotp(Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret), $engine->getTimestamp() + $step);
}

function wrongCode(User $user): string
{
    $valid = array_map(fn (int $step) => authenticatorCode($user, $step), [-1, 0, 1, 2]);

    return collect(['000000', '111111', '222222', '333333', '444444'])->first(fn (string $code) => ! in_array($code, $valid, true));
}

test('un invité est renvoyé vers la connexion des agents', function (string $url) {
    $this->get($url)->assertRedirect(route('admin.login'));
})->with(['/admin', '/admin/recherche?q=BSC', '/admin/double-authentification/activation', '/admin/_composants']);

test('la page de connexion des agents s’affiche', function () {
    $this->get('/admin/connexion')->assertOk()->assertSee('<html lang="fr"', false)->assertSee('Connexion des agents');
});

test('un chargeur et un agent sans rôle n’entrent pas dans l’administration', function (string $url) {
    $this->actingAs(User::factory()->inOrganization()->create())->get($url)->assertForbidden();
    $this->actingAs(User::factory()->staff()->create())->get($url)->assertForbidden();
    $this->actingAs(confirmedAgent())->get($url)->assertForbidden();
})->with(['/admin', '/admin/recherche', '/admin/double-authentification/activation', '/admin/_composants']);

test('un chargeur ne se connecte pas sur l’administration', function () {
    $shipper = User::factory()->inOrganization()->create();

    $this->post('/admin/connexion', ['email' => $shipper->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('un agent avec double authentification n’accède pas à l’espace chargeur', function () {
    $this->actingAs(confirmedAgent(StaffRole::SuperAdmin))->get('/espace')->assertForbidden();
});

test('un agent sans double authentification est renvoyé vers son activation', function (string $method, string $url) {
    $agent = User::factory()->staff(StaffRole::SuperAdmin)->create();

    $this->actingAs($agent)->call($method, $url)->assertRedirect(route('admin.two-factor.setup'));
})->with([
    ['GET', '/admin'],
    ['GET', '/admin/recherche'],
    ['GET', '/admin/_composants'],
    ['POST', '/admin/mes-notifications/lues'],
    ['GET', '/admin/pieces/bsc_document/00000000-0000-4000-8000-000000000001'],
    ['PUT', '/compte/profil'],
    ['PUT', '/compte/mot-de-passe'],
    ['DELETE', '/compte/double-authentification'],
]);

test('une activation commencée mais non confirmée ne donne aucun accès', function () {
    $agent = confirmedAgent(StaffRole::Support);
    $agent->forceFill(['two_factor_confirmed_at' => null])->save();

    $this->actingAs($agent)->get('/admin')->assertRedirect(route('admin.two-factor.setup'));
    $this->getJson('/admin')->assertForbidden();
});

test('l’agent non activé peut se déconnecter', function () {
    $this->actingAs(User::factory()->staff(StaffRole::Support)->create())->post('/deconnexion')->assertRedirect('/');
    $this->assertGuest();
});

test('le super administrateur du seeder se connecte, active la double authentification puis se reconnecte avec un code', function () {
    config(['portail.admin.email' => 'admin-test@example.com', 'portail.admin.password' => 'motdepasse2026']);
    $this->seed(StaffSeeder::class);
    $admin = User::query()->where('email', 'admin-test@example.com')->sole();
    $setup = route('admin.two-factor.setup');

    $this->post('/admin/connexion', ['email' => $admin->email, 'password' => 'motdepasse2026'])->assertRedirect('/admin');
    $this->get('/admin')->assertRedirect($setup);
    $this->get($setup)->assertRedirect(route('password.confirm'));
    $this->get('/confirmer-mot-de-passe')->assertOk()->assertSee('Confirmez votre mot de passe');
    $this->post('/confirmer-mot-de-passe', ['password' => 'faux'])->assertSessionHasErrors(['password' => 'Le mot de passe est incorrect.']);
    $this->post('/confirmer-mot-de-passe', ['password' => 'motdepasse2026'])->assertRedirect($setup);

    $this->get($setup)->assertOk()->assertSee('Commencer')->assertDontSee('<svg xmlns', false);
    $this->from($setup)->post('/compte/double-authentification')->assertRedirect($setup);
    $this->get($setup)->assertOk()->assertSee('QR code d’activation')
        ->assertSee(Fortify::currentEncrypter()->decrypt($admin->fresh()->two_factor_secret))
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->from($setup)->post('/compte/double-authentification/confirmation', ['code' => wrongCode($admin)])
        ->assertRedirect($setup);
    $this->get($setup)->assertSee('Ce code n’est pas valide.');
    $this->get('/admin')->assertRedirect($setup);

    $this->from($setup)->post('/compte/double-authentification/confirmation', ['code' => authenticatorCode($admin)])->assertRedirect($setup);
    $recoveryCode = $admin->fresh()->recoveryCodes()[0];
    $this->get($setup)->assertOk()->assertSee($recoveryCode);
    $this->get($setup)->assertOk()->assertDontSee($recoveryCode); // affichés une seule fois
    $this->get('/admin')->assertOk()->assertSee('Super administrateur');

    $this->post('/deconnexion');
    $this->assertGuest();
    $this->post('/admin/connexion', ['email' => $admin->email, 'password' => 'motdepasse2026'])->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
    $this->get('/admin')->assertRedirect(route('admin.login'));
    $this->post('/admin/double-authentification', ['code' => authenticatorCode($admin, 1)])->assertRedirect('/admin');
    $this->assertAuthenticatedAs($admin);
});

test('la seconde étape refuse un code faux et limite les essais', function () {
    $agent = confirmedAgent(StaffRole::Support);
    $this->post('/admin/connexion', ['email' => $agent->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    $this->get('/double-authentification')->assertOk()->assertSee('action="'.route('admin.two-factor.login.store').'"', false);

    $wrong = wrongCode($agent);
    foreach (range(1, config('portail.auth.attempts_per_minute')) as $attempt) {
        $this->post('/admin/double-authentification', ['code' => $wrong])->assertRedirect(route('two-factor.login'))->assertSessionHasErrors('code');
    }

    // La limite est commune aux deux adresses, même avec le bon code.
    $this->post('/admin/double-authentification', ['code' => authenticatorCode($agent)])->assertTooManyRequests();
    $this->post('/double-authentification', ['code' => authenticatorCode($agent)])->assertTooManyRequests();
    $this->assertGuest();
});

test('un code de secours ne sert qu’une fois', function () {
    $agent = confirmedAgent(StaffRole::Support);
    $login = fn () => $this->post('/admin/connexion', ['email' => $agent->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));

    $login();
    $this->post('/admin/double-authentification', ['recovery_code' => 'secours-un'])->assertRedirect('/admin');
    $this->assertAuthenticatedAs($agent);
    $this->post('/deconnexion');

    $login();
    $this->post('/admin/double-authentification', ['recovery_code' => 'secours-un'])
        ->assertSessionHasErrors(['recovery_code' => 'Ce code de secours n’est pas valide ou a déjà été utilisé.']);
    $this->assertGuest();
    $this->post('/admin/double-authentification', ['recovery_code' => 'secours-deux'])->assertRedirect('/admin');
});

test('la connexion d’un agent est journalisée sur le canal de l’administration', function () {
    $agent = confirmedAgent(StaffRole::Support);
    $this->post('/admin/connexion', ['email' => $agent->email, 'password' => 'password']);
    $this->post('/admin/double-authentification', ['code' => authenticatorCode($agent)]);

    expect(ActivityLog::query()->where('action', 'auth.login')->sole()->channel)->toBe(ActivityChannel::Admin);
});

test('sans mot de passe validé, la seconde étape renvoie à la connexion', function () {
    $this->get('/double-authentification')->assertRedirect(route('admin.login'));
    $this->post('/admin/double-authentification', ['code' => '123456'])->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
});

test('la connexion des agents est limitée', function () {
    foreach (range(1, config('portail.auth.attempts_per_minute')) as $attempt) {
        $this->post('/admin/connexion', ['email' => 'x@example.com', 'password' => 'faux'])->assertSessionHasErrors('email');
    }
    $this->post('/admin/connexion', ['email' => 'x@example.com', 'password' => 'faux'])->assertTooManyRequests();
});

test('un agent activé ne peut ni retirer, ni remplacer, ni relire sa clé', function (string $method, string $url) {
    $agent = confirmedAgent(StaffRole::SuperAdmin);
    $before = $agent->fresh()->getAttributes();

    $this->actingAs($agent)->withSession(['auth.password_confirmed_at' => time()])
        ->call($method, $url, ['force' => 1, 'code' => authenticatorCode($agent)])->assertForbidden();

    expect($agent->fresh()->getAttributes())->toBe($before);
})->with([
    ['DELETE', '/compte/double-authentification'],
    ['POST', '/compte/double-authentification'],
    ['POST', '/compte/double-authentification/confirmation'],
    ['GET', '/compte/double-authentification/qr-code'],
    ['GET', '/compte/double-authentification/cle'],
]);

test('un agent activé renouvelle ses codes de secours', function () {
    $agent = confirmedAgent(StaffRole::Support);
    $setup = route('admin.two-factor.setup');

    $this->actingAs($agent)->withSession(['auth.password_confirmed_at' => time()])
        ->from($setup)->post('/compte/double-authentification/codes-de-secours')->assertRedirect($setup);

    $codes = $agent->fresh()->recoveryCodes();
    expect($codes)->not->toContain('secours-un');
    $this->get($setup)->assertOk()->assertSee($codes[0]);
});

test('un chargeur garde la main sur sa double authentification', function () {
    $this->actingAs(User::factory()->inOrganization()->create())->withSession(['auth.password_confirmed_at' => time()])
        ->from('/espace')->delete('/compte/double-authentification')->assertRedirect('/espace');
});

test('un agent n’obtient ni session sur le portail ni jeton d’API', function () {
    $agent = confirmedAgent(StaffRole::SuperAdmin);
    $this->post('/connexion', ['email' => $agent->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->postJson('/api/v1/auth/login', ['login' => $agent->email, 'password' => 'password', 'device_name' => 'Test', 'platform' => 'android', 'app_version' => '1.0.0'])
        ->assertStatus(422);
    expect($agent->tokens()->count())->toBe(0);
});

test('un agent désactivé pendant sa session perd l’accès', function () {
    $agent = confirmedAgent(StaffRole::Support);
    $agent->forceFill(['is_active' => false])->save();

    $this->actingAs($agent)->get('/admin')->assertRedirect();
    $this->assertGuest();
});

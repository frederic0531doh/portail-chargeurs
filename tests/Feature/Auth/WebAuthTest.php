<?php

use App\Actions\Account\ChangePassword;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Models\User;
use App\Notifications\Account\ResetPasswordLink;
use App\Notifications\Account\VerifyEmailAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['app.url' => 'http://localhost']);
    Notification::fake();
});

$form = [
    'legal_name' => 'Structure Web', 'profile' => 'exporter', 'ncc' => 'WEB-1', 'rccm' => 'R1',
    'name' => 'Koffi Web', 'phone' => '+225 00 00 00 00 00', 'email' => 'web@example.com', 'password' => 'motdepasse2026',
    'terms_accepted' => '1',
];

test('l’inscription web crée le compte et la structure, puis demande la vérification', function () use ($form) {
    $this->post('http://localhost/en/inscription', $form)->assertRedirect('http://localhost/en/verification-email');

    $user = User::query()->sole();
    $this->assertAuthenticatedAs($user);
    expect($user->locale)->toBe('en')->and($user->currentOrganization()->verification_status)->toBe(VerificationStatus::Pending);
    Notification::assertSentToTimes($user, VerifyEmailAddress::class, 1);

    $this->get('http://localhost/espace')->assertRedirect('http://localhost/verification-email');
});

test('l’inscription web invalide renvoie les erreurs en français', function () use ($form) {
    $this->from('/inscription')->post('/inscription', [...$form, 'profile' => null])
        ->assertRedirect('/inscription')->assertSessionHasErrors(['profile' => 'Le champ profil est obligatoire.']);
});

test('le lien de vérification fonctionne dans chaque langue', function (string $locale, string $prefix) {
    $user = User::factory()->unverified()->inOrganization()->create(['locale' => $locale]);
    app()->setLocale($locale);
    $url = (new VerifyEmailAddress('123456'))->toMail($user)->actionUrl;

    expect($url)->toStartWith("http://localhost{$prefix}/verification-email/{$user->uuid}/");

    $this->get($url)->assertRedirect("http://localhost{$prefix}/connexion"); // connexion d'abord
    session()->forget('url.intended');
    $this->actingAs($user)->get($url.'0')->assertForbidden();
    $this->actingAs(User::factory()->unverified()->create())->get($url)->assertForbidden();
    $this->actingAs($user)->get($url)->assertRedirect("http://localhost{$prefix}/espace?verified=1");
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
})->with([['fr', ''], ['en', '/en']]);

test('l’e-mail de vérification est rédigé dans la langue du compte, avec lien et code', function () {
    app()->setLocale('en');
    $mail = (new VerifyEmailAddress('123456'))->toMail(User::factory()->create(['locale' => 'en']));
    expect((string) $mail->render())->toContain('123456')->toContain('Verify my address');

    app()->setLocale('fr');
    $html = (string) (new VerifyEmailAddress(null))->toMail(User::factory()->create())->render();
    expect($html)->toContain('Vérifier mon adresse')->not->toContain('saisissez le code')->not->toContain('having trouble');
});

test('le renvoi de vérification envoie un e-mail', function () {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user)->from('/verification-email')->post('/verification-email/renvoi')->assertRedirect('/verification-email');
    Notification::assertSentTo($user, VerifyEmailAddress::class);
});

test('la connexion ouvre l’espace et enregistre la date', function () {
    $user = User::factory()->inOrganization()->create(['email' => 'a@example.com']);

    $this->post('http://localhost/en/connexion', ['email' => 'A@example.com', 'password' => 'password'])->assertRedirect('http://localhost/en/espace');
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->last_login_at)->not->toBeNull();

    $this->post('/deconnexion')->assertRedirect('/');
    $this->assertGuest();
});

test('un agent OIC ou un compte désactivé ne se connecte pas sur le portail', function () {
    User::factory()->staff(StaffRole::SuperAdmin)->create(['email' => 's@example.com']);
    User::factory()->inOrganization()->create(['email' => 'd@example.com', 'is_active' => false]);

    $this->post('/connexion', ['email' => 's@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
    $this->post('/connexion', ['email' => 'd@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('la connexion d’administration n’admet que les agents', function () {
    Route::post('/admin/connexion', [AuthenticatedSessionController::class, 'store'])->middleware('web'); // future route de portail-admin
    User::factory()->inOrganization()->create(['email' => 'c@example.com']);
    $staff = User::factory()->staff(StaffRole::Support)->create(['email' => 's@example.com']);

    $this->post('/admin/connexion', ['email' => 'c@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
    $this->post('/admin/connexion', ['email' => 's@example.com', 'password' => 'password'])->assertRedirect('/admin');
    $this->assertAuthenticatedAs($staff);
});

test('la connexion et l’inscription web sont limitées', function () use ($form) {
    foreach (range(1, 5) as $i) {
        $this->post('/connexion', ['email' => 'x@example.com', 'password' => 'faux']);
        $this->post('/inscription', [...$form, 'email' => 'x']);
    }
    $this->post('/connexion', ['email' => 'x@example.com', 'password' => 'faux'])->assertTooManyRequests();
    $this->post('/inscription', $form)->assertTooManyRequests();
});

test('le mot de passe oublié répond pareil que le compte existe ou non, et envoie un lien localisé', function () {
    $user = User::factory()->create(['email' => 'a@example.com', 'locale' => 'en']);

    $this->post('/mot-de-passe-oublie', ['email' => 'a@example.com'])->assertSessionHas('success')->assertSessionHasNoErrors();
    $message = session('success');
    session()->flush();
    $this->post('/mot-de-passe-oublie', ['email' => 'x@example.com'])->assertSessionHas('success', $message)->assertSessionHasNoErrors();

    Notification::assertSentTo($user, ResetPasswordLink::class, function (ResetPasswordLink $n) use ($user) {
        app()->setLocale('en');

        return $n->toMail($user)->actionUrl === "http://localhost/en/reinitialiser-mot-de-passe/{$n->token}?email=a%40example.com";
    });
});

test('la réinitialisation web change le mot de passe et révoque les jetons mobiles', function () {
    $user = User::factory()->create();
    $user->createToken('A', ['shipper']);
    $token = Password::createToken($user);

    $this->post('/reinitialiser-mot-de-passe', ['token' => 'faux', 'email' => $user->email, 'password' => 'nouveau2026x', 'password_confirmation' => 'nouveau2026x'])
        ->assertSessionHasErrors('email');
    $this->post('/reinitialiser-mot-de-passe', ['token' => $token, 'email' => $user->email, 'password' => 'nouveau2026x', 'password_confirmation' => 'nouveau2026x'])
        ->assertRedirect('/connexion');

    expect(Hash::check('nouveau2026x', $user->fresh()->password))->toBeTrue()->and($user->tokens()->count())->toBe(0);
});

test('le profil et le mot de passe se modifient depuis le web', function () {
    $user = User::factory()->inOrganization()->create();
    $this->actingAs($user);

    $this->put('/compte/profil', ['name' => 'Autre Nom', 'email' => 'pirate@example.com'])->assertSessionHasNoErrors();
    $this->put('/compte/mot-de-passe', ['current_password' => 'faux', 'password' => 'nouveau2026x', 'password_confirmation' => 'nouveau2026x'])->assertSessionHasErrorsIn('updatePassword', 'current_password');
    $this->put('/compte/mot-de-passe', ['current_password' => 'password', 'password' => 'nouveau2026x', 'password_confirmation' => 'nouveau2026x'])->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->name)->toBe('Autre Nom')->and($user->email)->not->toBe('pirate@example.com')->and(Hash::check('nouveau2026x', $user->password))->toBeTrue();
});

test('la bascule de langue enregistre users.locale', function () {
    $user = User::factory()->inOrganization()->create();
    $this->get('/langue/en')->assertRedirect();
    expect($user->fresh()->locale)->toBe('fr');

    $this->actingAs($user)->get('/langue/en')->assertRedirect();
    expect($user->fresh()->locale)->toBe('en');
    $this->get('/langue/de')->assertNotFound();
    expect($user->fresh()->locale)->toBe('en');
});

test('l’espace chargeur : invité, non vérifié, agent OIC, sans structure, désactivé, chargeur', function () {
    $this->get('/espace')->assertRedirect(route('login'));
    $this->actingAs(User::factory()->unverified()->inOrganization()->create())->get('/espace')->assertRedirect(route('verification.notice'));
    $this->actingAs(User::factory()->staff(StaffRole::SuperAdmin)->create())->get('/espace')->assertForbidden();
    $this->actingAs(User::factory()->create())->get('/espace')->assertForbidden();
    $this->actingAs(User::factory()->inOrganization()->create(['is_active' => false]))->get('/espace')->assertRedirect(route('login'));
    $this->assertGuest();
    $this->actingAs(User::factory()->inOrganization()->create())->get('/espace')->assertOk();
});

test('le middleware staff n’admet que les agents actifs ayant un rôle', function () {
    Route::get('/admin/_test', fn () => 'ok')->middleware(['web', 'auth', 'staff']);

    $this->actingAs(User::factory()->inOrganization()->create())->get('/admin/_test')->assertForbidden();
    $this->actingAs(User::factory()->staff()->create())->get('/admin/_test')->assertForbidden();
    $this->actingAs(User::factory()->staff(StaffRole::Finance)->create())->get('/admin/_test')->assertOk();
    $this->actingAs(User::factory()->staff(StaffRole::Finance)->create(['is_active' => false]))->get('/admin/_test')->assertRedirect(route('admin.login'));
});

test('les passkeys ne sont pas activées', function () {
    expect(collect(Route::getRoutes())->filter(fn ($route) => str_contains($route->uri(), 'passkey')))->toBeEmpty()
        ->and(Schema::hasTable('passkeys'))->toBeFalse();
});

test('un changement de mot de passe ferme les autres sessions web', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    foreach (['courante', 'autre'] as $id) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    }
    DB::table('sessions')->insert(['id' => 'anonyme', 'payload' => '', 'last_activity' => time()]);

    app(ChangePassword::class)->handle($user, 'nouveau2026x', keepSessionId: 'courante');

    expect(DB::table('sessions')->orderBy('id')->pluck('id')->all())->toBe(['anonyme', 'courante']);
});

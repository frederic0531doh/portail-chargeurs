<?php

use App\Actions\Staff\ResetStaffTwoFactor;
use App\Actions\Staff\SendStaffPasswordReset;
use App\Enums\ActivityChannel;
use App\Enums\StaffRole;
use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\Staff\StaffPasswordResetLink;
use App\Notifications\Staff\StaffTwoFactorReset;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['app.url' => 'http://localhost', 'session.driver' => 'database']);
    Notification::fake();
});

const STAFF_RECOVERY_CODE = 'secours-agent-un';

/** @param  array<string, mixed>  $attributes */
function staffAccount(array $attributes = [], StaffRole ...$roles): User
{
    $user = User::factory()->staff(...$roles)->create();
    $user->forceFill([
        'two_factor_secret' => Fortify::currentEncrypter()->encrypt(app(Google2FA::class)->generateSecretKey()),
        'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode([STAFF_RECOVERY_CODE])),
        'two_factor_confirmed_at' => now(),
        ...$attributes,
    ])->save();

    return $user;
}

function superAdmin(array $attributes = []): User
{
    return staffAccount($attributes, StaffRole::SuperAdmin);
}

function staffSecret(User $user): string
{
    return Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
}

function staffTotp(User $user): string
{
    return app(Google2FA::class)->getCurrentOtp(staffSecret($user));
}

dataset('actions', [
    'mot de passe' => [SendStaffPasswordReset::class],
    'double authentification' => [ResetStaffTwoFactor::class],
]);

test('un super administrateur envoie un lien de nouveau mot de passe', function () {
    $admin = superAdmin();
    $agent = staffAccount([], StaffRole::Support);
    $before = $agent->fresh();

    app(SendStaffPasswordReset::class)->handle($agent, $admin, '  Mot de passe oublié  ');

    expect($agent->fresh()->password)->toBe($before->password)
        ->and($agent->fresh()->two_factor_secret)->toBe($before->two_factor_secret)
        ->and($agent->fresh()->remember_token)->not->toBe($before->remember_token);

    $log = ActivityLog::query()->sole();
    expect($log->action)->toBe('staff.password_reset_sent')->and($log->user_id)->toBe($admin->id)
        ->and($log->subject->is($agent))->toBeTrue()->and($log->changes)->toBe(['reason' => 'Mot de passe oublié']);

    Notification::assertSentToTimes($agent, StaffPasswordResetLink::class, 1);
    Notification::assertNothingSentTo($admin);
});

test('un super administrateur retire la double authentification, que l’agent doit réactiver', function () {
    $agent = staffAccount([], StaffRole::Support);

    app(ResetStaffTwoFactor::class)->handle($agent, superAdmin(), 'Téléphone perdu');

    $agent = $agent->fresh();
    expect($agent->two_factor_secret)->toBeNull()->and($agent->two_factor_recovery_codes)->toBeNull()
        ->and($agent->two_factor_confirmed_at)->toBeNull()->and(Hash::check('password', $agent->password))->toBeTrue();
    expect(ActivityLog::query()->sole()->only('action', 'changes'))
        ->toBe(['action' => 'staff.two_factor_reset', 'changes' => ['reason' => 'Téléphone perdu']]);
    Notification::assertSentToTimes($agent, StaffTwoFactorReset::class, 1);

    $this->post('/admin/connexion', ['email' => $agent->email, 'password' => 'password'])->assertRedirect('/admin');
    $this->get('/admin')->assertRedirect(route('admin.two-factor.setup'));
});

test('la réinitialisation ferme les sessions et les jetons de l’agent seulement', function (string $action) {
    $admin = superAdmin();
    $agent = staffAccount();
    $agent->createToken('A');
    foreach (['agent-1' => $agent->id, 'agent-2' => $agent->id, 'admin' => $admin->id] as $id => $userId) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'payload' => '', 'last_activity' => time()]);
    }

    app($action)->handle($agent, $admin, 'Motif');

    expect(DB::table('sessions')->pluck('id')->all())->toBe(['admin'])->and($agent->tokens()->count())->toBe(0);
})->with('actions');

test('la réinitialisation est refusée', function (string $action, Closure $case) {
    [$by, $target] = $case();
    $before = $target->fresh()->getAttributes();

    expect(fn () => app($action)->handle($target, $by, 'Motif'))->toThrow(AuthorizationException::class);
    expect($target->fresh()->getAttributes())->toBe($before)
        ->and(ActivityLog::query()->count())->toBe(0)->and(DB::table('password_reset_tokens')->count())->toBe(0);
    Notification::assertNothingSent();
})->with('actions')->with([
    'agent non super administrateur' => [fn () => [staffAccount([], ...array_filter(StaffRole::cases(), fn ($role) => $role !== StaffRole::SuperAdmin)), staffAccount()]],
    'super administrateur sans double authentification' => [fn () => [User::factory()->staff(StaffRole::SuperAdmin)->create(), staffAccount()]],
    'double authentification non confirmée' => [fn () => [superAdmin(['two_factor_confirmed_at' => null]), staffAccount()]],
    'super administrateur désactivé' => [fn () => [superAdmin(['is_active' => false]), staffAccount()]],
    'chargeur' => [fn () => [User::factory()->inOrganization()->create(), staffAccount()]],
    'soi-même' => [function () {
        $admin = superAdmin();

        return [$admin, $admin];
    }],
    'compte chargeur' => [function () {
        $shipper = User::factory()->inOrganization()->create();
        $shipper->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();

        return [superAdmin(), $shipper];
    }],
]);

test('la double authentification ne se retire que si elle existe, même non confirmée', function () {
    $admin = superAdmin();

    expect($admin->can('resetTwoFactor', User::factory()->staff()->create()))->toBeFalse()
        ->and($admin->can('resetTwoFactor', staffAccount(['two_factor_confirmed_at' => null])))->toBeTrue()
        ->and($admin->can('resetTwoFactor', superAdmin()))->toBeTrue();
});

test('le motif est obligatoire', function (string $action, string $reason) {
    $agent = staffAccount();

    expect(fn () => app($action)->handle($agent, superAdmin(), $reason))->toThrow(ValidationException::class);
    expect($agent->fresh()->two_factor_secret)->not->toBeNull()->and(ActivityLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with('actions')->with(['vide' => '', 'espaces' => '   ', 'trop long' => str_repeat('a', 2001)]);

test('le lien ne sert qu’une fois, mène à la connexion des agents et laisse la double authentification', function (string $prefix) {
    $agent = staffAccount([], StaffRole::Support);
    app(SendStaffPasswordReset::class)->handle($agent, superAdmin(), 'Oubli');
    $token = Notification::sent($agent, StaffPasswordResetLink::class)->sole()->token;
    $form = ['token' => $token, 'email' => $agent->email, 'password' => 'nouveau2026x', 'password_confirmation' => 'nouveau2026x'];
    $url = "http://localhost{$prefix}/reinitialiser-mot-de-passe";

    $this->post($url, [...$form, 'password' => 'court1', 'password_confirmation' => 'court1'])->assertSessionHasErrors('password');
    $this->post($url, $form)->assertRedirect('http://localhost/admin/connexion')->assertSessionHas('success');
    $this->assertGuest();
    expect(Hash::check('nouveau2026x', $agent->fresh()->password))->toBeTrue();

    $this->post($url, [...$form, 'password' => 'encore2026xx', 'password_confirmation' => 'encore2026xx'])->assertSessionHasErrors('email');
    expect(Hash::check('nouveau2026x', $agent->fresh()->password))->toBeTrue();

    $this->post('http://localhost/admin/connexion', ['email' => $agent->email, 'password' => 'nouveau2026x'])->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
    $this->post('http://localhost/admin/double-authentification', ['code' => staffTotp($agent)])->assertRedirect('/admin');
    $this->assertAuthenticatedAs($agent);
})->with(['français' => '', 'anglais' => '/en']);

test('un nouveau lien annule le précédent, et un lien expire', function () {
    $agent = staffAccount();
    $admin = superAdmin();
    $send = function () use ($agent, $admin) {
        app(SendStaffPasswordReset::class)->handle($agent, $admin, 'Oubli');

        return Notification::sent($agent, StaffPasswordResetLink::class)->last()->token;
    };
    $attempt = fn (string $token) => $this->post('/reinitialiser-mot-de-passe', ['token' => $token, 'email' => $agent->email, 'password' => 'nouveau2026x', 'password_confirmation' => 'nouveau2026x']);

    $first = $send();
    $second = $send();
    $attempt($first)->assertSessionHasErrors('email');

    $this->travel(config('auth.passwords.users.expire') + 1)->minutes();
    $attempt($second)->assertSessionHasErrors('email');
    expect(Hash::check('password', $agent->fresh()->password))->toBeTrue();
});

test('un chargeur qui change son mot de passe revient à la connexion du portail', function () {
    $shipper = User::factory()->inOrganization()->create();
    $token = Password::createToken($shipper);

    $this->post('http://localhost/en/reinitialiser-mot-de-passe', ['token' => $token, 'email' => $shipper->email, 'password' => 'nouveau2026x', 'password_confirmation' => 'nouveau2026x'])
        ->assertRedirect('http://localhost/en/connexion')->assertSessionHas('success');
});

test('ni le journal ni les e-mails ne contiennent de secret', function (string $locale) {
    $agent = staffAccount(['locale' => $locale]);
    $secret = staffSecret($agent);
    $hash = $agent->password;
    $admin = superAdmin();

    app(SendStaffPasswordReset::class)->handle($agent, $admin, 'Motif confidentiel');
    app(ResetStaffTwoFactor::class)->handle($agent, $admin, 'Motif confidentiel');

    app()->setLocale($locale);
    $link = Notification::sent($agent, StaffPasswordResetLink::class)->sole();
    $linkMail = $link->toMail($agent);
    $resetMail = Notification::sent($agent, StaffTwoFactorReset::class)->sole()->toMail($agent);
    $journal = ActivityLog::query()->get()->toJson();

    expect($linkMail->actionUrl)->toContain('/reinitialiser-mot-de-passe/'.$link->token)
        ->and($resetMail->actionUrl)->toBe('http://localhost/admin/connexion');

    foreach ([$journal, (string) $linkMail->render(), (string) $resetMail->render()] as $text) {
        expect($text)->not->toContain($secret)->not->toContain(STAFF_RECOVERY_CODE)->not->toContain($hash)
            ->not->toContain('notifications.'); // traductions manquantes
    }

    expect($journal)->not->toContain($link->token)
        ->and((string) $resetMail->render())->not->toContain($link->token)->not->toContain('confidentiel')
        ->and((string) $linkMail->render())->not->toContain('confidentiel');
})->with(['fr', 'en']);

test('une seconde étape commencée avant la réinitialisation renvoie à la connexion', function () {
    $agent = staffAccount([], StaffRole::Support);
    $this->post('/admin/connexion', ['email' => $agent->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    $code = staffTotp($agent);

    app(ResetStaffTwoFactor::class)->handle($agent, superAdmin(), 'Téléphone perdu');

    $this->post('/admin/double-authentification', ['code' => $code])->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
    $this->get('/double-authentification')->assertRedirect(route('admin.login'));
});

test('la commande réinitialise les accès et journalise sur le canal système', function () {
    $agent = staffAccount(['email' => 'agent@example.com'], StaffRole::SuperAdmin);
    $secret = staffSecret($agent);
    DB::table('sessions')->insert(['id' => 'agent', 'user_id' => $agent->id, 'payload' => '', 'last_activity' => time()]);

    $this->artisan('portail:reset-staff-access', ['email' => 'Agent@example.com', '--password' => true, '--two-factor' => true])
        ->expectsQuestion('Motif (inscrit au journal)', 'Téléphone perdu')
        ->expectsConfirmation('Confirmer ?', 'yes')
        ->doesntExpectOutputToContain($secret)
        ->doesntExpectOutputToContain('reinitialiser-mot-de-passe')
        ->assertSuccessful();

    expect($agent->fresh()->two_factor_secret)->toBeNull()->and(DB::table('sessions')->count())->toBe(0);

    $logs = ActivityLog::query()->orderBy('id')->get();
    expect($logs->pluck('action')->all())->toBe(['staff.two_factor_reset', 'staff.password_reset_sent'])
        ->and($logs->pluck('channel')->unique()->all())->toBe([ActivityChannel::System])
        ->and($logs->pluck('user_id')->unique()->all())->toBe([null])
        ->and($logs->pluck('changes.reason')->unique()->all())->toBe(['Téléphone perdu']);
    Notification::assertSentTo($agent, StaffPasswordResetLink::class);
    Notification::assertSentTo($agent, StaffTwoFactorReset::class);
});

test('la commande ne fait rien sans confirmation', function () {
    $agent = staffAccount(['email' => 'agent@example.com']);

    $this->artisan('portail:reset-staff-access', ['email' => $agent->email, '--two-factor' => true, '--reason' => 'Motif'])
        ->expectsConfirmation('Confirmer ?', 'no')->assertFailed();

    expect($agent->fresh()->two_factor_secret)->not->toBeNull()->and(ActivityLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('la commande refuse une demande incomplète ou un compte chargeur', function (array $arguments) {
    User::factory()->inOrganization()->create(['email' => 'chargeur@example.com']);
    User::factory()->staff()->create(['email' => 'agent@example.com']);

    $this->artisan('portail:reset-staff-access', $arguments)->assertFailed();
    expect(ActivityLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'sans option' => [['email' => 'agent@example.com', '--reason' => 'Motif']],
    'chargeur' => [['email' => 'chargeur@example.com', '--password' => true, '--reason' => 'Motif']],
    'inconnu' => [['email' => 'x@example.com', '--password' => true, '--reason' => 'Motif']],
    'motif vide' => [['email' => 'agent@example.com', '--password' => true, '--reason' => ' ']],
    'rien à retirer' => [['email' => 'agent@example.com', '--two-factor' => true, '--reason' => 'Motif']],
]);

test('un agent désactivé revient à la connexion des agents, avec un message', function (string $url) {
    Route::get('/admin/_test', fn () => 'ok')->middleware(['web', 'auth', 'staff']);

    $this->actingAs(staffAccount(['is_active' => false], StaffRole::Support))->get($url)
        ->assertRedirect('http://localhost/admin/connexion')->assertSessionHas('error', 'Ce compte est désactivé. Contactez l’OIC.');
    $this->assertGuest();
    $this->get('/admin/connexion')->assertOk()->assertSee('Ce compte est désactivé.');
})->with(['http://localhost/admin/_test', 'http://localhost/espace']);

test('la double authentification est journalisée sans secret', function () {
    $agent = staffAccount(['two_factor_confirmed_at' => null], StaffRole::Support);
    $secret = staffSecret($agent);
    $this->actingAs($agent)->withSession(['auth.password_confirmed_at' => time()]);

    $this->post('/compte/double-authentification/confirmation', ['code' => '000000x']);
    expect(ActivityLog::query()->count())->toBe(0);

    $this->post('/compte/double-authentification/confirmation', ['code' => staffTotp($agent)])->assertSessionHasNoErrors();
    $this->post('/compte/double-authentification/codes-de-secours')->assertSessionHasNoErrors();
    $codes = $agent->fresh()->recoveryCodes();

    $this->post('/deconnexion');
    $this->post('/admin/connexion', ['email' => $agent->email, 'password' => 'password']);
    $this->post('/admin/double-authentification', ['recovery_code' => $codes[0]])->assertRedirect('/admin');

    $logs = ActivityLog::query()->orderBy('id')->get();
    expect($logs->pluck('action')->all())->toBe(['auth.two_factor_enabled', 'auth.recovery_codes_regenerated', 'auth.recovery_code_used', 'auth.login'])
        ->and($logs->pluck('user_id')->unique()->all())->toBe([$agent->id])
        ->and($logs->toJson())->not->toContain($secret)->not->toContain($codes[0])->not->toContain($codes[1]);
});

test('la règle des mots de passe s’applique à un agent', function (string $password) {
    $agent = staffAccount([], StaffRole::Support);

    $this->actingAs($agent)->put('/compte/mot-de-passe', ['current_password' => 'password', 'password' => $password, 'password_confirmation' => $password])
        ->assertSessionHasErrorsIn('updatePassword', 'password');
    expect(Hash::check('password', $agent->fresh()->password))->toBeTrue();
})->with(['9 caractères' => 'abcdefgh1', 'sans chiffre' => 'abcdefghijk', 'sans lettre' => '12345678901']);

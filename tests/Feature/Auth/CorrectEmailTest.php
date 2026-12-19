<?php

use App\Actions\Account\CorrectUnverifiedEmail;
use App\Enums\CodePurpose;
use App\Enums\StaffRole;
use App\Exceptions\EmailCorrectionRefused;
use App\Models\ActivityLog;
use App\Models\OneTimeCode;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Account\VerifyEmailAddress;
use App\Support\OneTimeCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

const CORRECT_EMAIL_WEB = '/verification-email/adresse';
const CORRECT_EMAIL_API = '/api/v1/auth/email';

beforeEach(function () {
    $this->withoutVite();
    config(['app.url' => 'http://localhost']);
    Notification::fake();
});

function typoUser(array $attributes = [], string $organizationEmail = 'faute@example.com'): User
{
    return User::factory()->unverified()
        ->inOrganization(Organization::factory()->create(['email' => $organizationEmail]))
        ->create(['email' => 'faute@example.com', ...$attributes]);
}

function correction(array $override = []): array
{
    return ['email' => 'juste@example.com', 'current_password' => 'password', ...$override];
}

/** Requête de l'application mobile, sans session web. */
function asMobile(User $user)
{
    app('auth')->forgetGuards();
    app('auth')->shouldUse('web');
    session()->flush();

    return test()->withHeader('Accept-Language', 'fr')->withToken($user->createToken('A', ['shipper'])->plainTextToken);
}

/** Lien de vérification pour l'adresse actuelle du compte. */
function verificationLink(User $user): string
{
    return (new VerifyEmailAddress(null))->toMail($user)->actionUrl;
}

test('web : l’adresse est corrigée, celle de la structure suit, un message part vers la nouvelle', function () {
    $user = typoUser();

    $this->actingAs($user)->put(CORRECT_EMAIL_WEB, correction(['email' => ' Juste@Example.com ']))
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', __('domain.email_corrected'));

    $fresh = $user->fresh();
    expect($fresh->email)->toBe('juste@example.com')->and($fresh->hasVerifiedEmail())->toBeFalse()
        ->and($fresh->currentOrganization()->email)->toBe('juste@example.com');
    Notification::assertSentToTimes($user, VerifyEmailAddress::class, 1);
    Notification::assertSentTo($user, VerifyEmailAddress::class,
        fn ($notification, $channels, User $notifiable) => $notifiable->routeNotificationFor('mail') === 'juste@example.com' && $notification->code !== null);
});

test('API : l’adresse est corrigée et le code reçu la vérifie', function () {
    $user = typoUser();

    asMobile($user)->putJson(CORRECT_EMAIL_API, correction())->assertOk()
        ->assertJsonPath('data.email', 'juste@example.com')
        ->assertJsonPath('data.email_verified', false)
        ->assertJsonPath('data.organization.email', 'juste@example.com');

    $code = Notification::sent($user, VerifyEmailAddress::class)->sole()->code;
    asMobile($user)->postJson('/api/v1/auth/email/verify', ['code' => $code])->assertOk()->assertJsonPath('data.email_verified', true);
});

test('en anglais, la page et la langue sont gardées', function () {
    $this->actingAs(typoUser())->put('http://localhost/en'.CORRECT_EMAIL_WEB, correction())
        ->assertRedirect('http://localhost/en/verification-email')
        ->assertSessionHas('success', trans('domain.email_corrected', locale: 'en'));
});

test('l’adresse propre à la structure n’est pas modifiée', function () {
    $user = typoUser(organizationEmail: 'contact@example.com');
    $this->actingAs($user)->put(CORRECT_EMAIL_WEB, correction())->assertSessionHas('success');

    expect($user->fresh()->currentOrganization()->email)->toBe('contact@example.com')
        ->and(ActivityLog::query()->pluck('action')->all())->toBe(['account.email_corrected']);
});

test('le journal garde le champ et le canal, jamais les adresses', function () {
    $user = typoUser();
    asMobile($user)->putJson(CORRECT_EMAIL_API, correction())->assertOk();

    $logs = ActivityLog::query()->orderBy('id')->get();
    expect($logs->pluck('action')->all())->toBe(['account.email_corrected', 'organization.updated'])
        ->and($logs->pluck('user_id')->unique()->all())->toBe([$user->id])
        ->and($logs->first()->channel->value)->toBe('api')
        ->and($logs->first()->changes)->toBe(['fields' => ['email']])
        ->and($logs->toJson())->not->toContain('example.com');
});

test('l’ancien lien est refusé, le nouveau accepté', function () {
    $user = typoUser();
    $oldLink = verificationLink($user);
    $this->actingAs($user)->put(CORRECT_EMAIL_WEB, correction())->assertSessionHas('success');

    $fresh = $user->fresh();
    $this->actingAs($fresh)->get($oldLink)->assertForbidden();
    expect($fresh->fresh()->hasVerifiedEmail())->toBeFalse();
    $this->actingAs($fresh)->get(verificationLink($fresh))->assertRedirect('http://localhost/espace?verified=1');
    expect($fresh->fresh()->hasVerifiedEmail())->toBeTrue();
});

test('les anciens codes, de vérification et de mot de passe, sont refusés', function () {
    $user = typoUser();
    $codes = app(OneTimeCodes::class);
    $verification = $codes->issue($user, CodePurpose::EmailVerification);
    $reset = $codes->issue($user, CodePurpose::PasswordReset);

    asMobile($user)->putJson(CORRECT_EMAIL_API, correction())->assertOk();
    expect(OneTimeCode::query()->pluck('purpose')->all())->toBe([CodePurpose::EmailVerification]); // le nouveau seulement

    asMobile($user)->postJson('/api/v1/auth/email/verify', ['code' => $verification])->assertUnprocessable()->assertJsonValidationErrors('code');
    foreach (['faute@example.com', 'juste@example.com'] as $email) {
        $this->postJson('/api/v1/auth/reset-password', ['email' => $email, 'code' => $reset, 'password' => 'nouveau2026x', 'password_confirmation' => 'nouveau2026x'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
    }
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse()->and(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('l’ancien jeton de mot de passe est supprimé et refusé avec les deux adresses', function () {
    $user = typoUser();
    $token = Password::createToken($user);
    $this->actingAs($user)->put(CORRECT_EMAIL_WEB, correction())->assertSessionHas('success');
    expect(DB::table('password_reset_tokens')->count())->toBe(0);

    $this->post('/deconnexion');
    foreach (['faute@example.com', 'juste@example.com'] as $email) {
        $this->post('/reinitialiser-mot-de-passe', ['token' => $token, 'email' => $email, 'password' => 'nouveau2026x', 'password_confirmation' => 'nouveau2026x'])
            ->assertSessionHasErrors('email');
    }
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('une vérification en cours pour l’ancienne adresse ne valide pas la nouvelle', function () {
    $user = typoUser();
    $stale = User::query()->find($user->id);
    app(CorrectUnverifiedEmail::class)->handle($user, 'juste@example.com');

    expect($stale->markEmailAsVerified())->toBeFalse()->and($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('les champs sont contrôlés sur les deux canaux', function (array $override, string $field, string $message) {
    User::factory()->create(['email' => 'prise@example.com']);
    $user = typoUser();

    $this->actingAs($user)->put(CORRECT_EMAIL_WEB, correction($override))->assertRedirect(route('verification.notice'))
        ->assertSessionHasErrorsIn('correctEmail', [$field => $message]);
    expect(session()->getOldInput())->not->toHaveKey('current_password');

    asMobile($user)->putJson(CORRECT_EMAIL_API, correction($override))->assertUnprocessable()
        ->assertJsonPath('code', 'validation.failed')->assertJsonPath("errors.{$field}.0", $message);

    expect($user->fresh()->email)->toBe('faute@example.com');
    Notification::assertNothingSent();
})->with([
    'mauvais mot de passe' => [['current_password' => 'faux'], 'current_password', 'Le mot de passe est incorrect.'],
    'mot de passe absent' => [['current_password' => null], 'current_password', 'Le champ mot de passe actuel est obligatoire.'],
    'adresse prise' => [['email' => 'Prise@example.com'], 'email', 'Cette valeur est déjà utilisée pour le champ e-mail.'],
    'adresse invalide' => [['email' => 'juste'], 'email', 'Le champ e-mail doit être une adresse e-mail valide.'],
    'adresse absente' => [['email' => null], 'email', 'Le champ e-mail est obligatoire.'],
    'adresse inchangée' => [['email' => 'FAUTE@example.com'], 'email', 'C’est déjà l’adresse de votre compte. Demandez plutôt un nouveau message.'],
]);

test('une adresse prise après la validation donne une erreur de champ', function () {
    User::factory()->create(['email' => 'juste@example.com']);
    $user = typoUser();

    expect(fn () => app(CorrectUnverifiedEmail::class)->handle($user, 'juste@example.com'))
        ->toThrow(function (ValidationException $e) {
            expect($e->errorBag)->toBe('correctEmail')->and($e->errors())->toHaveKey('email');
        });
    expect($user->fresh()->email)->toBe('faute@example.com');
    Notification::assertNothingSent();
});

test('un e-mail déjà vérifié ne se corrige pas ici', function () {
    $user = typoUser(['email_verified_at' => now()]);

    $this->actingAs($user)->put(CORRECT_EMAIL_WEB, [])->assertRedirect(route('app.dashboard'))
        ->assertSessionHas('error', __('domain.email_already_verified'));
    asMobile($user)->putJson(CORRECT_EMAIL_API, correction())->assertConflict()->assertJsonPath('code', 'auth.email_already_verified');

    expect($user->fresh()->email)->toBe('faute@example.com');
});

test('un agent OIC et un compte désactivé sont refusés par l’action et par l’API', function (Closure $account, string $code) {
    $user = $account();

    expect(fn () => app(CorrectUnverifiedEmail::class)->handle($user, 'juste@example.com'))
        ->toThrow(function (EmailCorrectionRefused $e) use ($code) {
            expect($e->errorCode)->toBe($code)->and($e->getStatusCode())->toBe(403);
        });
    asMobile($user)->putJson(CORRECT_EMAIL_API, correction())->assertUnauthorized();
    expect(User::query()->where('email', 'juste@example.com')->exists())->toBeFalse();
})->with([
    'agent' => [fn () => User::factory()->unverified()->staff(StaffRole::SuperAdmin)->create(), 'auth.shipper_only'],
    'désactivé' => [fn () => typoUser(['is_active' => false]), 'auth.account_disabled'],
]);

test('un agent OIC et un compte désactivé sont refusés sur le web', function () {
    $this->actingAs(User::factory()->unverified()->staff(StaffRole::SuperAdmin)->create())
        ->put(CORRECT_EMAIL_WEB, correction())->assertForbidden();
    $this->actingAs(typoUser(['is_active' => false]))
        ->put(CORRECT_EMAIL_WEB, correction())->assertRedirect(route('login'));
    $this->assertGuest();
    expect(User::query()->where('email', 'juste@example.com')->exists())->toBeFalse();
});

test('un invité est refusé', function () {
    $this->put(CORRECT_EMAIL_WEB, correction())->assertRedirect(route('login'));
    $this->putJson(CORRECT_EMAIL_API, correction())->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
});

test('les envois sont limités à 5 par minute sur chaque canal', function () {
    $user = typoUser();
    $this->actingAs($user);
    foreach (range(1, 5) as $i) {
        $this->put(CORRECT_EMAIL_WEB, correction(['current_password' => 'faux']))->assertRedirect();
    }
    $this->put(CORRECT_EMAIL_WEB, correction())->assertTooManyRequests();

    asMobile($user);
    foreach (range(1, 5) as $i) {
        $this->putJson(CORRECT_EMAIL_API, correction(['current_password' => 'faux']))->assertUnprocessable();
    }
    $this->putJson(CORRECT_EMAIL_API, correction())->assertTooManyRequests()->assertJsonPath('code', 'rate_limited');
    expect($user->fresh()->email)->toBe('faute@example.com');
});

test('un compte fait 5 corrections par heure au plus', function () {
    $user = typoUser();
    foreach (range(1, 5) as $i) {
        app(CorrectUnverifiedEmail::class)->handle($user, "essai{$i}@example.com");
    }

    $this->actingAs($user->fresh())->put(CORRECT_EMAIL_WEB, correction())->assertRedirect(route('verification.notice'))
        ->assertSessionHas('error', __('domain.too_many_email_changes'))->assertSessionHasInput('email', 'juste@example.com');
    asMobile($user)->putJson(CORRECT_EMAIL_API, correction())->assertTooManyRequests()
        ->assertJsonPath('code', 'auth.too_many_email_changes')->assertJsonStructure(['retry_after']);
    expect($user->fresh()->email)->toBe('essai5@example.com');

    $this->travel(61)->minutes();
    asMobile($user)->putJson(CORRECT_EMAIL_API, correction())->assertOk();
});

test('sans code disponible, l’API ne modifie rien et le web envoie le lien seul', function () {
    $user = typoUser();
    foreach (range(1, 5) as $i) {
        app(OneTimeCodes::class)->issue($user, CodePurpose::EmailVerification);
    }

    asMobile($user)->putJson(CORRECT_EMAIL_API, correction())->assertTooManyRequests()->assertJsonPath('code', 'auth.too_many_codes');
    expect($user->fresh()->email)->toBe('faute@example.com')->and(OneTimeCode::query()->count())->toBe(1)
        ->and(ActivityLog::query()->count())->toBe(0);
    Notification::assertNothingSent();

    $this->app['auth']->forgetGuards();
    $this->app['auth']->shouldUse('web');
    $this->flushHeaders()->actingAs($user->fresh())->put(CORRECT_EMAIL_WEB, correction())->assertSessionHas('success');
    Notification::assertSentTo($user, VerifyEmailAddress::class, fn ($notification) => $notification->code === null);
});

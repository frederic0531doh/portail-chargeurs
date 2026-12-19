<?php

use App\Enums\CodePurpose;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Models\IdempotencyKey;
use App\Models\OneTimeCode;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Account\PasswordResetCode;
use App\Notifications\Account\VerifyEmailAddress;
use App\Notifications\Organization\OrganizationToReview;
use App\Support\OneTimeCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function registration(array $override = []): array
{
    return [
        'legal_name' => 'Structure Test SA',
        'profile' => 'importer',
        'ncc' => 'test 0001 a',
        'rccm' => 'TEST-RCCM',
        'name' => 'Awa Test',
        'phone' => '+225 00 00 00 00 00',
        'email' => 'Awa@Example.com',
        'password' => 'motdepasse2026',
        'terms_accepted' => true,
        'device_name' => 'Téléphone de test',
        ...$override,
    ];
}

function register(array $override = [], ?string $key = null)
{
    return test()->postJson('/api/v1/auth/register', registration($override), ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
}

beforeEach(function () {
    Notification::fake();
    $this->withHeader('Accept-Language', 'fr'); // le client de test envoie « en-us » par défaut
});

test('l’inscription crée le compte, la structure en attente, un jeton, et envoie un code', function () {
    $officer = User::factory()->staff(StaffRole::AccountOfficer)->create();
    $editor = User::factory()->staff(StaffRole::Editor)->create();

    $response = register()->assertCreated()
        ->assertJsonPath('user.email', 'awa@example.com')
        ->assertJsonPath('user.email_verified', false)
        ->assertJsonPath('organization.verification_status', 'pending')
        ->assertJsonPath('organization.ncc', 'TEST0001A')
        ->assertJsonMissingPath('user.id')
        ->assertJsonMissingPath('organization.id');

    $user = User::query()->where('email', 'awa@example.com')->sole();

    expect($user->isShipper())->toBeTrue()
        ->and($user->organizationRole())->toBe(OrganizationRole::Owner)
        ->and(Hash::check('motdepasse2026', $user->password))->toBeTrue()
        ->and($user->tokens()->sole()->expires_at->diffInDays(now(), true))->toBeGreaterThan(89);

    Notification::assertSentTo($user, VerifyEmailAddress::class, fn ($n) => preg_match('/^\d{6}$/', $n->code) === 1);
    Notification::assertSentTo($officer, OrganizationToReview::class);
    Notification::assertNotSentTo($editor, OrganizationToReview::class);

    $this->withToken($response->json('token'))->getJson('/api/v1/me')->assertOk();
});

test('l’inscription valide les données', function (array $override, string $field) {
    User::factory()->create(['email' => 'pris@example.com']);
    Organization::factory()->create(['ncc' => 'PRIS01']);

    register($override)->assertUnprocessable()->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors($field);
    expect(User::query()->count())->toBe(1);
})->with([
    'e-mail déjà pris, casse différente' => [['email' => 'PRIS@example.com'], 'email'],
    'NCC déjà pris, espaces différents' => [['ncc' => 'pris 01'], 'ncc'],
    'profil inconnu' => [['profile' => 'autre'], 'profile'],
    'mot de passe faible' => [['password' => 'court1'], 'password'],
    'téléphone invalide' => [['phone' => 'abc'], 'phone'],
    'conditions refusées' => [['terms_accepted' => false], 'terms_accepted'],
    'conditions absentes' => [['terms_accepted' => null], 'terms_accepted'],
    'sans appareil' => [['device_name' => null], 'device_name'],
    'type incorrect' => [['ncc' => ['a']], 'ncc'],
]);

test('l’inscription ne permet pas de choisir son type, son rôle ou son statut', function () {
    register(['type' => 'staff', 'is_active' => false, 'verification_status' => 'verified'])->assertCreated();

    expect(User::query()->sole()->isShipper())->toBeTrue()
        ->and(Organization::query()->sole()->verification_status)->toBe(VerificationStatus::Pending);
});

test('l’inscription rejouée avec la même clé renvoie la même réponse sans doublon', function () {
    $key = (string) Str::uuid();
    $first = register(key: $key)->assertCreated()->assertHeaderMissing('Idempotency-Replayed');
    $second = register(key: $key)->assertCreated()->assertHeader('Idempotency-Replayed', 'true');

    expect($second->json())->toBe($first->json())->and(User::query()->count())->toBe(1);

    // Le jeton n'est jamais conservé en clair.
    expect(DB::table('idempotency_keys')->value('response'))->not->toContain(explode('|', $first->json('token'))[1]);
});

test('la clé d’idempotence est obligatoire, propre à une requête, libérée après une erreur', function () {
    $this->postJson('/api/v1/auth/register', registration())->assertBadRequest()->assertJsonPath('code', 'idempotency.key_required');
    $this->postJson('/api/v1/auth/register', registration(), ['Idempotency-Key' => 'abc'])->assertBadRequest();

    $key = (string) Str::uuid();
    register(['phone' => 'abc'], $key)->assertUnprocessable();
    register(key: $key)->assertCreated();
    register(['legal_name' => 'Autre'], $key)->assertUnprocessable()->assertJsonPath('code', 'idempotency.key_reused');
});

test('une requête identique en cours donne 409, puis la réservation abandonnée expire', function () {
    $key = (string) Str::uuid();
    register(key: $key)->assertCreated();
    $record = IdempotencyKey::query()->sole();
    $record->update(['status_code' => null, 'response' => null, 'locked_at' => now()]);

    register(key: $key)->assertConflict()->assertJsonPath('code', 'idempotency.in_progress');

    $this->travel(2)->minutes();
    register(key: $key)->assertUnprocessable()->assertJsonValidationErrors('email'); // traitée de nouveau : le compte existe
});

test('la connexion renvoie un jeton par appareil et remplace le précédent', function () {
    $user = User::factory()->inOrganization()->create(['email' => 'a@example.com']);
    $login = fn (string $device) => $this->postJson('/api/v1/auth/login', ['login' => ' A@example.com', 'password' => 'password', 'device_name' => $device])
        ->assertOk()->assertJsonStructure(['token', 'expires_at', 'user' => ['uuid'], 'organization' => ['uuid']])->json('token');

    $first = $login('Téléphone');
    $login('Tablette');
    $login('Téléphone');

    expect($user->tokens()->count())->toBe(2)->and($user->fresh()->last_login_at)->not->toBeNull();
    $this->withToken($first)->getJson('/api/v1/me')->assertUnauthorized();
});

test('la connexion refuse sans dire pourquoi', function (Closure $account, string $password) {
    $account();

    $this->postJson('/api/v1/auth/login', ['login' => 'a@example.com', 'password' => $password, 'device_name' => 'T'])
        ->assertUnprocessable()->assertJsonPath('errors.login.0', 'Ces identifiants ne correspondent à aucun compte actif.');
    expect(DB::table('personal_access_tokens')->count())->toBe(0);
})->with([
    'compte inconnu' => [fn () => null, 'password'],
    'mauvais mot de passe' => [fn () => User::factory()->create(['email' => 'a@example.com']), 'faux'],
    'compte désactivé' => [fn () => User::factory()->create(['email' => 'a@example.com', 'is_active' => false]), 'password'],
    'agent OIC' => [fn () => User::factory()->staff(StaffRole::SuperAdmin)->create(['email' => 'a@example.com']), 'password'],
]);

test('la connexion ne contourne pas la double authentification', function () {
    User::factory()->create(['email' => 'a@example.com', 'two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()]);

    $this->postJson('/api/v1/auth/login', ['login' => 'a@example.com', 'password' => 'password', 'device_name' => 'T'])
        ->assertForbidden()->assertJsonPath('code', 'auth.two_factor_required');
});

test('la connexion valide les champs', function () {
    $this->postJson('/api/v1/auth/login')->assertUnprocessable()->assertJsonValidationErrors(['login', 'password', 'device_name']);
});

test('la connexion est limitée à 5 essais par minute', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/auth/login', ['login' => 'a@example.com', 'password' => 'faux', 'device_name' => 'T'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', ['login' => 'a@example.com', 'password' => 'faux', 'device_name' => 'T'])
        ->assertTooManyRequests()->assertJsonPath('code', 'rate_limited')->assertJsonStructure(['retry_after'])->assertHeader('Retry-After');
});

test('les essais répartis sur plusieurs adresses sont limités par compte', function () {
    foreach (range(1, 10) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
            ->postJson('/api/v1/auth/login', ['login' => 'a@example.com', 'password' => 'faux', 'device_name' => 'T'])->assertUnprocessable();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
        ->postJson('/api/v1/auth/login', ['login' => 'a@example.com', 'password' => 'faux', 'device_name' => 'T'])->assertTooManyRequests();
});

test('la déconnexion révoque le jeton courant seulement', function () {
    $user = User::factory()->inOrganization()->create();
    $current = $user->createToken('A', ['shipper'])->plainTextToken;
    $other = $user->createToken('B', ['shipper'])->plainTextToken;

    $this->withToken($current)->postJson('/api/v1/auth/logout')->assertNoContent();

    $this->app['auth']->forgetGuards();
    $this->withToken($current)->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
    $this->app['auth']->forgetGuards();
    $this->withToken($other)->getJson('/api/v1/me')->assertOk();
});

test('le code reçu par e-mail vérifie l’adresse, une seule fois', function () {
    $user = User::factory()->unverified()->inOrganization()->create();
    $code = app(OneTimeCodes::class)->issue($user, CodePurpose::EmailVerification);
    $this->withToken($user->createToken('A', ['shipper'])->plainTextToken);

    $this->postJson('/api/v1/auth/email/verify', ['code' => 'abc'])->assertJsonValidationErrors('code');
    $this->postJson('/api/v1/auth/email/verify', ['code' => $code === '000000' ? '000001' : '000000'])->assertJsonValidationErrors('code');
    $this->postJson('/api/v1/auth/email/verify', ['code' => $code])->assertOk()->assertJsonPath('data.email_verified', true);

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue()->and(OneTimeCode::query()->count())->toBe(0);
});

test('un code expire, se bloque après 5 essais et ne sert que pour son usage', function () {
    $codes = app(OneTimeCodes::class);
    $user = User::factory()->unverified()->create();
    $wrong = fn (string $code) => $code === '000000' ? '000001' : '000000';

    $code = $codes->issue($user, CodePurpose::EmailVerification);
    expect($codes->consume($user, CodePurpose::PasswordReset, $code))->toBeFalse();
    $this->travel(16)->minutes();
    expect($codes->consume($user, CodePurpose::EmailVerification, $code))->toBeFalse();

    $code = $codes->issue($user, CodePurpose::EmailVerification);
    foreach (range(1, 5) as $i) {
        $codes->consume($user, CodePurpose::EmailVerification, $wrong($code));
    }
    expect($codes->consume($user, CodePurpose::EmailVerification, $code))->toBeFalse();
});

test('le renvoi du code est limité à 5 par heure', function () {
    $user = User::factory()->unverified()->inOrganization()->create();
    $this->withToken($user->createToken('A', ['shipper'])->plainTextToken);

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/auth/email/resend')->assertStatus(202);
    }
    $this->travel(2)->minutes();
    $this->postJson('/api/v1/auth/email/resend')->assertTooManyRequests()->assertJsonPath('code', 'auth.too_many_codes');

    Notification::assertSentToTimes($user, VerifyEmailAddress::class, 5);
});

test('la vérification de l’e-mail demande un jeton', function (string $path) {
    $this->postJson($path)->assertUnauthorized();
})->with(['/api/v1/auth/email/verify', '/api/v1/auth/email/resend', '/api/v1/auth/logout']);

test('le mot de passe oublié répond pareil que le compte existe ou non', function () {
    $user = User::factory()->create(['email' => 'a@example.com']);
    $staff = User::factory()->staff(StaffRole::Support)->create(['email' => 's@example.com']);

    $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'a@example.com'])->assertStatus(202)->json();
    $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'x@example.com'])->assertStatus(202)->json();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 's@example.com'])->assertStatus(202);
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'x'])->assertJsonValidationErrors('email');

    expect($known)->toBe($unknown);
    Notification::assertSentTo($user, PasswordResetCode::class);
    Notification::assertNotSentTo($staff, PasswordResetCode::class);
});

test('la réinitialisation change le mot de passe et révoque tous les jetons', function () {
    $user = User::factory()->create(['email' => 'a@example.com']);
    $user->createToken('A', ['shipper']);
    $code = app(OneTimeCodes::class)->issue($user, CodePurpose::PasswordReset);
    $body = ['email' => 'a@example.com', 'code' => $code, 'password' => 'nouveau2026x', 'password_confirmation' => 'nouveau2026x'];

    $this->postJson('/api/v1/auth/reset-password', [...$body, 'password_confirmation' => 'autre'])->assertJsonValidationErrors('password');
    $this->postJson('/api/v1/auth/reset-password', [...$body, 'email' => 'x@example.com'])->assertJsonValidationErrors('code');
    $this->postJson('/api/v1/auth/reset-password', $body)->assertOk();
    $this->postJson('/api/v1/auth/reset-password', $body)->assertJsonValidationErrors('code');

    expect(Hash::check('nouveau2026x', $user->fresh()->password))->toBeTrue()->and($user->tokens()->count())->toBe(0);
});

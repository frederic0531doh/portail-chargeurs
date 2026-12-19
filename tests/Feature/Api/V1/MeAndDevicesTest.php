<?php

use App\Enums\OrganizationRole;
use App\Models\ActivityLog;
use App\Models\Device;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

// Le client de test envoie « en-us » par défaut.
beforeEach(fn () => $this->withHeader('Accept-Language', 'fr'));

function signIn(User $user, array $abilities = ['shipper']): string
{
    app('auth')->forgetGuards();
    $token = $user->createToken('Test', $abilities, now()->addDays(90))->plainTextToken;
    test()->withToken($token);

    return $token;
}

test('chaque point d’accès protégé refuse un invité', function (string $method, string $path) {
    $this->json($method, $path)->assertUnauthorized()->assertExactJson(['message' => 'Connexion requise.', 'code' => 'auth.unauthenticated']);
})->with([['GET', '/api/v1/me'], ['PATCH', '/api/v1/me'], ['PUT', '/api/v1/me/password'], ['POST', '/api/v1/devices'], ['DELETE', '/api/v1/devices']]);

test('une session du portail web n’ouvre pas l’API', function () {
    $this->actingAs(User::factory()->inOrganization()->create(), 'web')->getJson('/api/v1/me')->assertUnauthorized();
});

test('un jeton expiré, sans capacité, ou d’un compte désactivé est refusé', function () {
    $user = User::factory()->inOrganization()->create();

    signIn($user, ['autre']);
    $this->getJson('/api/v1/me')->assertForbidden()->assertJsonPath('code', 'auth.forbidden');

    signIn($user);
    $this->travel(91)->days();
    $this->getJson('/api/v1/me')->assertUnauthorized();
    $this->travelBack();

    signIn($user);
    $user->forceFill(['is_active' => false])->save();
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

test('un jeton utilisé est prolongé de 90 jours', function () {
    $user = User::factory()->inOrganization()->create();
    signIn($user);
    $this->travel(60)->days();
    $this->getJson('/api/v1/me')->assertOk();
    $this->app['auth']->forgetGuards();
    $this->travel(60)->days();
    $this->getJson('/api/v1/me')->assertOk();
});

test('/me donne la structure, le rôle et les droits', function (OrganizationRole $role, bool $verified, array $can) {
    $organization = $verified ? Organization::factory()->verified()->create() : Organization::factory()->create();
    signIn(User::factory()->inOrganization($organization, $role)->create());

    $response = $this->getJson('/api/v1/me')->assertOk()
        ->assertJsonPath('data.organization.uuid', $organization->uuid)->assertJsonPath('data.role', $role->value)
        ->assertJsonMissingPath('data.id')->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.two_factor_secret');

    expect(array_keys(array_filter($response->json('data.can'))))->toBe($can);
})->with([
    'titulaire vérifié' => [OrganizationRole::Owner, true, ['create_drafts', 'submit_bsc', 'issue_dut', 'publish_freight', 'submit_field_request', 'pay', 'view_freight_contacts', 'manage_members']],
    'gestionnaire vérifié' => [OrganizationRole::Manager, true, ['create_drafts', 'submit_bsc', 'issue_dut', 'publish_freight', 'submit_field_request', 'pay', 'view_freight_contacts']],
    'agent vérifié' => [OrganizationRole::Agent, true, ['create_drafts', 'view_freight_contacts']],
    'titulaire non vérifié' => [OrganizationRole::Owner, false, ['create_drafts', 'manage_members']],
]);

test('/me fonctionne sans structure et ignore une invitation non acceptée', function () {
    $user = User::factory()->create();
    Organization::factory()->create()->members()->attach($user, ['role' => OrganizationRole::Agent, 'accepted_at' => null]);
    signIn($user);

    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.organization', null)->assertJsonPath('data.can.create_drafts', false);
});

test('PATCH /me change nom, téléphone et langue, rien d’autre', function () {
    $user = User::factory()->inOrganization()->create(['email' => 'a@example.com']);
    signIn($user);

    $this->patchJson('/api/v1/me', ['name' => 'Nouveau Nom', 'locale' => 'en', 'email' => 'b@example.com', 'type' => 'staff'])
        ->assertOk()->assertJsonPath('data.name', 'Nouveau Nom')->assertJsonPath('data.locale', 'en')->assertJsonPath('data.email', 'a@example.com');
    $this->patchJson('/api/v1/me', ['locale' => 'de', 'name' => ''])->assertJsonValidationErrors(['locale', 'name']);

    expect($user->fresh()->isShipper())->toBeTrue();

    $log = ActivityLog::query()->where('action', 'account.updated')->sole();
    expect($log->channel->value)->toBe('api')->and(json_encode($log->changes))->not->toContain('Nouveau Nom')
        ->and($log->ip_hash)->toHaveLength(64);
});

test('le changement de mot de passe garde l’appareil courant et révoque les autres', function () {
    $user = User::factory()->inOrganization()->create();
    $user->createToken('Autre', ['shipper']);
    signIn($user);

    $this->putJson('/api/v1/me/password', ['current_password' => 'faux', 'password' => 'nouveau2026x', 'password_confirmation' => 'nouveau2026x'])
        ->assertJsonValidationErrors('current_password');
    $this->putJson('/api/v1/me/password', ['current_password' => 'password', 'password' => 'nouveau2026x', 'password_confirmation' => 'nouveau2026x'])
        ->assertNoContent();

    expect($user->tokens()->pluck('name')->all())->toBe(['Test'])->and(Hash::check('nouveau2026x', $user->fresh()->password))->toBeTrue();
});

test('un appareil est enregistré, mis à jour, puis retiré', function () {
    $user = User::factory()->inOrganization()->create();
    signIn($user);

    $this->postJson('/api/v1/devices', ['platform' => 'android', 'push_token' => 'jeton-1', 'app_version' => '1.0.0'])->assertNoContent();
    $this->postJson('/api/v1/devices', ['platform' => 'android', 'push_token' => 'jeton-1', 'app_version' => '1.1.0'])->assertNoContent();
    expect($user->devices()->sole()->app_version)->toBe('1.1.0');

    $this->deleteJson('/api/v1/devices', ['push_token' => 'jeton-1'])->assertNoContent();
    expect(Device::query()->count())->toBe(0);

    $this->postJson('/api/v1/devices', ['platform' => 'windows'])->assertJsonValidationErrors(['platform', 'push_token']);
    $this->deleteJson('/api/v1/devices')->assertJsonValidationErrors('push_token');
});

test('un chargeur ne retire pas l’appareil d’un autre', function () {
    $device = Device::factory()->create();
    signIn(User::factory()->inOrganization()->create());

    $this->deleteJson('/api/v1/devices', ['push_token' => $device->push_token])->assertNoContent();
    expect($device->fresh())->not->toBeNull();
});

test('la déconnexion supprime l’appareil du jeton', function () {
    signIn(User::factory()->inOrganization()->create());
    $this->postJson('/api/v1/devices', ['platform' => 'ios', 'push_token' => 'jeton-1'])->assertNoContent();
    $this->postJson('/api/v1/auth/logout')->assertNoContent();

    expect(Device::query()->count())->toBe(0);
});

test('les appareils demandent un e-mail vérifié et une structure', function () {
    signIn(User::factory()->unverified()->inOrganization()->create());
    $this->postJson('/api/v1/devices', ['platform' => 'ios', 'push_token' => 'x'])->assertForbidden()->assertJsonPath('code', 'auth.unverified');

    signIn(User::factory()->create());
    $this->postJson('/api/v1/devices', ['platform' => 'ios', 'push_token' => 'x'])->assertForbidden()->assertJsonPath('code', 'auth.organization_required');
});

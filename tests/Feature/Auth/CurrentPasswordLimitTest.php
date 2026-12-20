<?php

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->inOrganization()->create();
    $this->actingAs($this->user);
    $this->input = fn (string $current, string $new = 'nouveau2026x') => ['current_password' => $current, 'password' => $new, 'password_confirmation' => $new];
    $this->web = fn (string $current, string $new = 'nouveau2026x') => $this->from('/espace/profil')->put('/compte/mot-de-passe', ($this->input)($current, $new));
});

test('après 5 erreurs, même le bon mot de passe est refusé sur le web, puis accepté après le délai', function () {
    foreach (range(1, 5) as $i) {
        ($this->web)('faux')->assertSessionHasErrorsIn('updatePassword', 'current_password');
    }
    ($this->web)('password')->assertRedirect('/espace/profil')->assertSessionHas('error', __('domain.auth_too_many_password_attempts', ['minutes' => 15]));
    expect(Hash::check('password', $this->user->fresh()->password))->toBeTrue();

    $this->travel(16)->minutes();
    ($this->web)('password')->assertSessionHasNoErrors();
    expect(Hash::check('nouveau2026x', $this->user->fresh()->password))->toBeTrue();
});

test('la limite est commune au web et à l’API, et ne dépend pas de l’adresse IP', function () {
    foreach (range(1, 3) as $i) {
        ($this->web)('faux');
    }
    asShipper($this->user);
    foreach (['10.0.0.1', '10.0.0.2'] as $ip) {
        $this->withServerVariables(['REMOTE_ADDR' => $ip])->putJson('/api/v1/me/password', ($this->input)('faux'))->assertJsonValidationErrors('current_password');
    }

    $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.3'])->putJson('/api/v1/me/password', ($this->input)('password'))
        ->assertTooManyRequests()->assertJsonPath('code', 'auth.too_many_password_attempts')->assertHeader('Retry-After');
    expect($response->json('retry_after'))->toBeGreaterThan(0)->toBeLessThanOrEqual(900);
});

test('l’usage normal n’est pas gêné : champ vide ou nouveau mot de passe refusé ne comptent pas', function () {
    foreach (range(1, 4) as $i) {
        ($this->web)('faux');
    }
    foreach (range(1, 6) as $i) {
        ($this->web)('')->assertSessionHasErrorsIn('updatePassword', 'current_password');
    }
    foreach (range(1, 6) as $i) {
        ($this->web)('password', 'court1')->assertSessionHasErrorsIn('updatePassword', 'password')->assertSessionMissing('error');
    }
    ($this->web)('password')->assertSessionHasNoErrors();
});

test('les erreurs d’un compte ne bloquent pas un autre compte', function () {
    foreach (range(1, 6) as $i) {
        ($this->web)('faux');
    }
    $this->actingAs(User::factory()->inOrganization(Organization::factory()->create(), OrganizationRole::Agent)->create());
    ($this->web)('password')->assertSessionHasNoErrors()->assertSessionMissing('error');
});

<?php

use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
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

test('la confirmation du mot de passe partage la limite du changement de mot de passe', function (Closure $account) {
    $this->withoutVite();
    $this->actingAs($account());
    $page = route('password.confirm');
    $confirm = fn (string $password) => $this->from($page)->post($page, ['password' => $password]);

    foreach (range(1, 3) as $i) {
        $confirm('faux')->assertRedirect($page)->assertSessionHasErrors('password');
    }
    $confirm('')->assertSessionHasErrors('password'); // ne compte pas
    foreach (range(1, 2) as $i) {
        ($this->web)('faux')->assertSessionHasErrorsIn('updatePassword', 'current_password');
    }

    $confirm('password')->assertRedirect($page)->assertSessionHas('error', __('domain.auth_too_many_password_attempts', ['minutes' => 15]))
        ->assertSessionMissing('auth.password_confirmed_at');
    $this->get($page)->assertOk()->assertSee('Trop d’erreurs');
    $this->postJson($page, ['password' => 'password'])->assertTooManyRequests();

    $this->travel(16)->minutes();
    $confirm('password')->assertSessionHasNoErrors()->assertSessionHas('auth.password_confirmed_at');
})->with([
    'chargeur' => [fn () => User::factory()->inOrganization()->create()],
    'agent' => [fn () => confirmedAgent(StaffRole::SuperAdmin)],
]);

test('une confirmation juste remet le compteur à zéro', function () {
    foreach (range(1, 2) as $round) {
        foreach (range(1, 4) as $i) {
            $this->post(route('password.confirm.store'), ['password' => 'faux'])->assertSessionHasErrors('password');
        }
        $this->post(route('password.confirm.store'), ['password' => 'password'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->travel(61)->seconds(); // limite de débit propre à cette adresse
    }
});

test('un agent bloqué reprend l’activation de sa double authentification après le délai', function () {
    $agent = User::factory()->staff(StaffRole::Support)->create();
    $this->withoutVite()->actingAs($agent);
    $setup = route('admin.two-factor.setup');

    $this->get($setup)->assertRedirect(route('password.confirm'));
    foreach (range(1, 6) as $i) {
        $this->post(route('password.confirm.store'), ['password' => 'faux']);
    }
    $this->get($setup)->assertRedirect(route('password.confirm'));

    $this->travel(16)->minutes();
    $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect($setup);
    $this->get($setup)->assertOk();
    $this->post('/compte/double-authentification')->assertSessionHasNoErrors();
    expect($agent->fresh()->two_factor_secret)->not->toBeNull();
});

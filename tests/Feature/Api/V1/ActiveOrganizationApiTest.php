<?php

use App\Enums\OrganizationRole;
use App\Enums\VerificationStatus;
use App\Models\BscRequest;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->first = Organization::factory()->verified()->create(['legal_name' => 'Première SA']);
    $this->second = Organization::factory()->verified()->create(['legal_name' => 'Seconde SA']);
    $this->user = User::factory()->inOrganization($this->first)->inOrganization($this->second, OrganizationRole::Agent)->create();
    asShipper($this->user);
    // Autre appareil, ou portail web : même compte, autre connexion.
    $this->switchElsewhere = function (Organization $organization) {
        $this->user->fresh()->forceFill(['current_organization_id' => $organization->id])->save();
        app('auth')->forgetGuards();
    };
});

test('la personne lit ses structures et en change', function () {
    $this->getJson('/api/v1/me/organizations')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.uuid', $this->first->uuid)->assertJsonPath('data.0.role', 'owner')->assertJsonPath('data.0.is_active', true)
        ->assertJsonPath('data.1.uuid', $this->second->uuid)->assertJsonPath('data.1.role', 'agent')->assertJsonPath('data.1.is_active', false)
        ->assertJsonMissingPath('data.0.id');

    $this->putJson('/api/v1/me/organization', ['organization_uuid' => $this->second->uuid])->assertOk()
        ->assertJsonPath('data.organization.uuid', $this->second->uuid)->assertJsonPath('data.role', 'agent')->assertJsonPath('data.can.submit_bsc', false);

    app('auth')->forgetGuards();
    $this->getJson('/api/v1/organization')->assertOk()->assertJsonPath('data.uuid', $this->second->uuid);
    $this->getJson('/api/v1/me/organizations')->assertJsonPath('data.0.is_active', false)->assertJsonPath('data.1.is_active', true);
});

test('une structure étrangère ou inconnue donne 404, un identifiant invalide 422, un invité 401', function () {
    foreach ([Organization::factory()->create()->uuid, (string) Str::uuid()] as $uuid) {
        $this->putJson('/api/v1/me/organization', ['organization_uuid' => $uuid])->assertNotFound()->assertJsonPath('code', 'not_found');
    }
    $this->putJson('/api/v1/me/organization')->assertJsonValidationErrors('organization_uuid');
    $this->putJson('/api/v1/me/organization', ['organization_uuid' => 'x'])->assertJsonValidationErrors('organization_uuid');
    expect($this->user->fresh()->current_organization_id)->toBeNull();

    app('auth')->forgetGuards();
    $this->flushHeaders();
    $this->getJson('/api/v1/me/organizations')->assertUnauthorized();
    $this->putJson('/api/v1/me/organization', ['organization_uuid' => $this->first->uuid])->assertUnauthorized();
});

test('après un changement ailleurs, une adresse qui dépend de la structure active refuse l’ancienne', function (string $method, string $path) {
    ($this->switchElsewhere)($this->second);

    $this->withHeader('X-Organization', $this->first->uuid)->json($method, '/api/v1'.$path)->assertConflict()
        ->assertJsonPath('code', 'organization.not_active')->assertJsonPath('active_organization', ['uuid' => $this->second->uuid, 'legal_name' => 'Seconde SA']);
    expect(BscRequest::query()->count())->toBe(0)->and($this->second->members()->count())->toBe(1);
})->with([
    ['GET', '/dashboard'], ['GET', '/search?q=x'], ['GET', '/bsc'], ['POST', '/bsc'], ['GET', '/organization'], ['PATCH', '/organization'],
    ['PUT', '/organization/identity'], ['POST', '/organization/resubmit'], ['POST', '/organization/leave'], ['POST', '/organization/documents'],
    ['GET', '/organization/members'], ['POST', '/organization/invitations'],
]);

test('un brouillon hors connexion n’est jamais créé dans une autre structure que la sienne', function () {
    $draft = ['client_uuid' => (string) Str::uuid(), 'vessel_name' => 'Navire'];
    ($this->switchElsewhere)($this->second);
    $this->withHeader('X-Organization', $this->first->uuid);

    $this->postJson('/api/v1/bsc', $draft)->assertConflict();
    $this->putJson('/api/v1/me/organization', ['organization_uuid' => $this->first->uuid])->assertOk(); // l'en-tête n'y est pas contrôlé
    app('auth')->forgetGuards();
    $uuid = $this->postJson('/api/v1/bsc', $draft)->assertCreated()->assertJsonPath('data.organization', ['uuid' => $this->first->uuid, 'legal_name' => 'Première SA'])->json('data.uuid');

    // Réponse perdue, structure changée, application sans l'en-tête : le même dossier revient, sans doublon.
    ($this->switchElsewhere)($this->second);
    $this->withoutHeader('X-Organization')->postJson('/api/v1/bsc', $draft)->assertOk()->assertJsonPath('data.uuid', $uuid);
    expect(BscRequest::query()->count())->toBe(1);
});

test('un dossier nommé reste accessible quelle que soit la structure affichée', function () {
    $bsc = BscRequest::factory()->for($this->first)->create();
    ($this->switchElsewhere)($this->second);

    $this->withHeader('X-Organization', $this->first->uuid)->getJson("/api/v1/bsc/{$bsc->uuid}")->assertOk()->assertJsonPath('data.organization.uuid', $this->first->uuid);
    $this->patchJson("/api/v1/bsc/{$bsc->uuid}", ['vessel_name' => 'Navire'])->assertOk();
    expect($bsc->fresh())->vessel_name->toBe('Navire')->organization_id->toBe($this->first->id);
});

test('une clé d’idempotence rejouée après un changement rend la première réponse une fois la structure retrouvée', function () {
    $this->first->forceFill(['verification_status' => VerificationStatus::Rejected])->save();
    $input = ['legal_name' => 'Première SA', 'profile' => 'importer', 'ncc' => 'A-2', 'rccm' => 'R-1'];
    $this->withHeaders(['X-Organization' => $this->first->uuid, 'Idempotency-Key' => (string) Str::uuid()]);
    $this->postJson('/api/v1/organization/resubmit', $input)->assertOk();

    ($this->switchElsewhere)($this->second);
    $this->postJson('/api/v1/organization/resubmit', $input)->assertConflict()->assertJsonPath('code', 'organization.not_active');
    ($this->switchElsewhere)($this->first);
    $this->postJson('/api/v1/organization/resubmit', $input)->assertOk()->assertHeader('Idempotency-Replayed', 'true');
});

test('accepter une invitation rend la nouvelle structure active', function () {
    $third = Organization::factory()->verified()->create();
    OrganizationInvitation::factory()->for($third)->withToken('jeton')->create(['email' => $this->user->email]);

    $this->postJson('/api/v1/auth/invitations/accept', ['token' => 'jeton'])->assertOk()->assertJsonPath('data.organization.uuid', $third->uuid);
    expect($this->user->fresh()->currentOrganization()->is($third))->toBeTrue();
});

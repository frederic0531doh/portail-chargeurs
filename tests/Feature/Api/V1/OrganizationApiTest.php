<?php

use App\Enums\OrganizationRole;
use App\Enums\ReviewStatus;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Models\Device;
use App\Models\Organization;
use App\Models\OrganizationDocument;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\Organization\MemberInvited;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');
    $this->withHeader('Accept-Language', 'fr');
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Structure A', 'ncc' => 'A-1', 'rccm' => 'R-1']);
    $this->owner = User::factory()->inOrganization($this->organization)->create();
});

/** @return array<string, mixed> */
function identityInput(array $data = []): array
{
    return ['legal_name' => 'Structure A', 'profile' => 'importer', 'ncc' => 'A-2', 'rccm' => 'R-1', ...$data];
}

test('chaque point d’accès de la structure refuse un invité', function (string $method, string $path) {
    $this->json($method, '/api/v1'.str_replace('{id}', (string) Str::uuid(), $path))->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
})->with([
    ['GET', '/organization'], ['PATCH', '/organization'], ['PUT', '/organization/identity'], ['POST', '/organization/resubmit'], ['POST', '/organization/leave'],
    ['GET', '/organization/documents'], ['POST', '/organization/documents'], ['POST', '/organization/documents/{id}'],
    ['GET', '/organization/documents/{id}/download'], ['DELETE', '/organization/documents/{id}'],
    ['GET', '/organization/members'], ['PATCH', '/organization/members/{id}'], ['DELETE', '/organization/members/{id}'],
    ['GET', '/organization/invitations'], ['POST', '/organization/invitations'], ['POST', '/organization/invitations/{id}/resend'], ['DELETE', '/organization/invitations/{id}'],
    ['POST', '/auth/invitations/accept'],
]);

test('GET et PATCH /organization donnent la structure, le rôle et les boutons', function () {
    asShipper($this->owner);

    $this->getJson('/api/v1/organization')->assertOk()->assertJsonPath('data.uuid', $this->organization->uuid)->assertJsonPath('data.role', 'owner')
        ->assertJsonMissingPath('data.id')
        ->assertJsonPath('data.actions', ['can_edit_contact' => true, 'can_change_identity' => true, 'can_resubmit' => false, 'can_view_documents' => true,
            'can_add_document' => true, 'can_manage_members' => true, 'can_leave' => false]);

    $this->patchJson('/api/v1/organization', ['city' => 'Abidjan', 'ncc' => 'PIRATE'])->assertOk()->assertJsonPath('data.city', 'Abidjan')->assertJsonPath('data.ncc', 'A-1');
    $this->patchJson('/api/v1/organization', ['email' => 'faux', 'phone' => null])->assertJsonValidationErrors(['email', 'phone']);

    asShipper(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());
    $this->patchJson('/api/v1/organization', ['city' => 'Man'])->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    $this->getJson('/api/v1/organization')->assertOk()->assertJsonPath('data.actions.can_view_documents', false)->assertJsonPath('data.actions.can_leave', true);
});

test('PUT /organization/identity exige la confirmation puis ramène en vérification', function () {
    asShipper($this->owner);

    $this->putJson('/api/v1/organization/identity', identityInput())->assertUnprocessable()->assertJsonValidationErrors('reverification_accepted');
    $this->putJson('/api/v1/organization/identity', identityInput(['reverification_accepted' => true]))->assertOk()
        ->assertJsonPath('data.verification_status', 'pending')->assertJsonPath('data.actions.can_change_identity', false);
    $this->putJson('/api/v1/organization/identity', identityInput(['reverification_accepted' => true, 'ncc' => 'A-3']))->assertConflict()->assertJsonPath('code', 'organization.identity_locked');
});

test('POST /organization/resubmit renvoie une structure refusée, une seule fois par clé', function () {
    asShipper($this->owner);
    $this->postJson('/api/v1/organization/resubmit', identityInput())->assertStatus(400)->assertJsonPath('code', 'idempotency.key_required');
    $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/organization/resubmit', identityInput())
        ->assertConflict()->assertJsonPath('code', 'organization.invalid_transition');

    $this->organization->forceFill(['verification_status' => VerificationStatus::Rejected, 'rejection_reason' => 'x'])->save();
    $key = (string) Str::uuid();
    asShipper($this->owner);
    $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/organization/resubmit', identityInput())->assertOk()->assertJsonPath('data.verification_status', 'pending');
    $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/organization/resubmit', identityInput())->assertOk()->assertHeader('Idempotency-Replayed', 'true');

    expect($this->organization->statusHistories()->count())->toBe(1);
});

test('une pièce est ajoutée, téléchargée par adresse signée, remplacée puis retirée', function () {
    asShipper($this->owner);

    $piece = $this->post('/api/v1/organization/documents', ['kind' => 'rccm', 'file' => uploadOf('rccm.pdf')], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.kind', 'rccm')->assertJsonPath('data.status', 'pending')->assertJsonMissingPath('data.path')->json('data');
    $this->post('/api/v1/organization/documents', ['kind' => 'passeport', 'file' => uploadOf('a.pdf', 'texte')], ['Accept' => 'application/json'])->assertJsonValidationErrors(['kind', 'file']);

    $this->get($piece['download_url'])->assertOk()->assertDownload('rccm.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->getJson(Str::before($piece['download_url'], '?'))->assertForbidden();

    $new = $this->post("/api/v1/organization/documents/{$piece['uuid']}", ['file' => uploadOf('net.pdf')], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.kind', 'rccm')->json('data');
    $this->getJson('/api/v1/organization/documents')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $new['uuid']);
    $this->getJson($piece['download_url'])->assertNotFound();

    OrganizationDocument::query()->where('uuid', $new['uuid'])->sole()->forceFill(['status' => ReviewStatus::Accepted])->save();
    $this->deleteJson("/api/v1/organization/documents/{$new['uuid']}")->assertConflict()->assertJsonPath('code', 'organization.document_locked');
    $this->getJson('/api/v1/organization/documents')->assertJsonPath('data.0.actions', ['can_replace' => false, 'can_delete' => false]);
});

test('les pièces d’une autre structure sont introuvables, et interdites à un simple agent', function () {
    $document = OrganizationDocument::factory()->for($this->organization)->create();
    asShipper($this->owner);
    $url = $this->getJson('/api/v1/organization/documents')->json('data.0.download_url');
    $path = "/api/v1/organization/documents/{$document->uuid}";
    $calls = fn () => [$this->getJson($url), $this->post($path, ['file' => uploadOf('a.pdf')], ['Accept' => 'application/json']), $this->deleteJson($path)];

    asShipper(User::factory()->inOrganization()->create());
    foreach ($calls() as $response) {
        $response->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    asShipper(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());
    foreach ([...$calls(), $this->getJson('/api/v1/organization/documents')] as $response) {
        $response->assertForbidden();
    }

    expect($document->fresh()->trashed())->toBeFalse();
});

test('la liste des membres, le rôle et le retrait', function () {
    $member = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    asShipper($this->owner);

    $this->getJson('/api/v1/organization/members')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.is_self', true)->assertJsonPath('data.0.actions', ['can_change_role' => false, 'can_remove' => false])
        ->assertJsonPath('data.1.uuid', $member->uuid)->assertJsonPath('data.1.actions', ['can_change_role' => true, 'can_remove' => true]);

    $this->patchJson("/api/v1/organization/members/{$member->uuid}", ['role' => 'chef'])->assertJsonValidationErrors('role');
    $this->patchJson("/api/v1/organization/members/{$member->uuid}", ['role' => 'manager'])->assertNoContent();
    expect($member->fresh()->organizationRole())->toBe(OrganizationRole::Manager);

    $this->deleteJson("/api/v1/organization/members/{$this->owner->uuid}")->assertConflict()->assertJsonPath('code', 'organization.own_membership');
    $this->deleteJson("/api/v1/organization/members/{$member->uuid}")->assertNoContent();
    $this->deleteJson("/api/v1/organization/members/{$member->uuid}")->assertNotFound();
});

test('les membres et invitations d’une autre structure sont introuvables ; un gestionnaire n’y accède pas', function () {
    $stranger = User::factory()->inOrganization()->create();
    $invitation = OrganizationInvitation::factory()->create();
    $calls = fn () => [
        $this->patchJson("/api/v1/organization/members/{$stranger->uuid}", ['role' => 'agent']), $this->deleteJson("/api/v1/organization/members/{$stranger->uuid}"),
        $this->postJson("/api/v1/organization/invitations/{$invitation->uuid}/resend"), $this->deleteJson("/api/v1/organization/invitations/{$invitation->uuid}"),
    ];

    asShipper($this->owner);
    foreach ($calls() as $response) {
        $response->assertNotFound();
    }

    asShipper(User::factory()->inOrganization($this->organization, OrganizationRole::Manager)->create());
    foreach ([...$calls(), $this->getJson('/api/v1/organization/members'), $this->getJson('/api/v1/organization/invitations'),
        $this->postJson('/api/v1/organization/invitations', ['email' => 'x@example.com', 'role' => 'agent'])] as $response) {
        $response->assertForbidden();
    }
});

test('inviter ne révèle pas si l’adresse a un compte', function () {
    User::factory()->inOrganization()->create(['email' => 'inscrit@example.com']);
    User::factory()->staff(StaffRole::Support)->create(['email' => 'agent@example.com']);
    Notification::fake();
    asShipper($this->owner);

    $answers = array_map(fn (string $email) => $this->postJson('/api/v1/organization/invitations', ['email' => $email, 'role' => 'agent'])
        ->assertCreated()->collect('data')->except(['uuid', 'email', 'expires_at', 'created_at'])->all(), ['inconnu@example.com', 'inscrit@example.com', 'agent@example.com']);

    expect($answers[1])->toBe($answers[0])->and($answers[2])->toBe($answers[0])
        ->and($answers[0])->toBe(['role' => 'agent', 'role_label' => 'Agent', 'status' => 'pending', 'status_label' => 'En attente']);
    Notification::assertSentOnDemandTimes(MemberInvited::class, 3);
    $this->getJson('/api/v1/organization/invitations')->assertOk()->assertJsonCount(3, 'data');
});

test('un nouveau membre lit l’invitation, crée son compte et reçoit son jeton', function () {
    OrganizationInvitation::factory()->for($this->organization)->withToken('jeton')->create(['email' => 'nouveau@example.com']);

    $this->postJson('/api/v1/auth/invitations/preview', ['token' => 'jeton'])->assertOk()
        ->assertJsonPath('data.organization', 'Structure A')->assertJsonPath('data.email', 'nouveau@example.com')->assertJsonPath('data.account_exists', false);
    $this->postJson('/api/v1/auth/invitations/preview', ['token' => 'autre'])->assertNotFound()->assertJsonPath('code', 'invitation.invalid');

    $input = ['token' => 'jeton', 'name' => 'Awa', 'phone' => '+225 01 02 03 04 05', 'password' => 'motdepasse2026', 'terms_accepted' => true, 'device_name' => 'Mobile'];
    $token = $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/auth/invitations/register', $input)->assertCreated()
        ->assertJsonPath('user.email', 'nouveau@example.com')->assertJsonPath('user.email_verified', true)->assertJsonPath('organization.uuid', $this->organization->uuid)->json('token');

    $this->withToken($token)->getJson('/api/v1/organization')->assertOk()->assertJsonPath('data.role', 'agent');
});

test('une personne inscrite sans structure accepte avec son jeton', function () {
    OrganizationInvitation::factory()->for($this->organization)->withToken('jeton')->create(['email' => 'inscrit@example.com', 'role' => OrganizationRole::Manager]);
    $this->postJson('/api/v1/auth/invitations/preview', ['token' => 'jeton']);

    asShipper(User::factory()->inOrganization()->create());
    $this->postJson('/api/v1/auth/invitations/accept', ['token' => 'jeton'])->assertForbidden()->assertJsonPath('code', 'invitation.wrong_account');

    asShipper(User::factory()->create(['email' => 'inscrit@example.com']));
    $this->postJson('/api/v1/auth/invitations/accept', ['token' => 'jeton'])->assertOk()
        ->assertJsonPath('data.organization.uuid', $this->organization->uuid)->assertJsonPath('data.role', 'manager');
});

test('quitter sa seule structure révoque le jeton et retire l’appareil', function () {
    $member = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    asShipper($member);
    $this->postJson('/api/v1/devices', ['platform' => 'ios', 'push_token' => 'jeton-push'])->assertNoContent();

    $this->postJson('/api/v1/organization/leave')->assertNoContent();
    app('auth')->forgetGuards();

    $this->getJson('/api/v1/me')->assertUnauthorized();
    expect(Device::query()->count())->toBe(0);

    asShipper($this->owner);
    $this->postJson('/api/v1/organization/leave')->assertConflict()->assertJsonPath('code', 'organization.last_owner');
});

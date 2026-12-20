<?php

use App\Actions\Organization\ChangeOrganizationIdentity;
use App\Enums\BscStatus;
use App\Enums\OrganizationDocumentKind;
use App\Enums\OrganizationRole;
use App\Enums\ReviewStatus;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Models\ActivityLog;
use App\Models\BscRequest;
use App\Models\Organization;
use App\Models\OrganizationDocument;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\Organization\OrganizationDocumentRefused;
use App\Notifications\Organization\OrganizationStatusUpdated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Notification::fake();
});

function accountOfficer(): User
{
    $officer = confirmedAgent(StaffRole::AccountOfficer);
    test()->actingAs($officer);

    return $officer;
}

function structure(string $name, VerificationStatus $status = VerificationStatus::Pending, array $attributes = []): Organization
{
    return Organization::factory()->create(['legal_name' => $name, 'verification_status' => $status, ...$attributes]);
}

function pieceOf(Organization $organization, ReviewStatus $status = ReviewStatus::Pending, array $attributes = []): OrganizationDocument
{
    return OrganizationDocument::factory()->for($organization)->create(['status' => $status, ...$attributes]);
}

/** @return array<string, array{string, array<string, string>}> */
function structureWrites(Organization $organization, OrganizationDocument $document): array
{
    $piece = ['organization' => $organization->uuid, 'document' => $document->uuid];

    return [
        'vérifier' => [route('admin.organizations.verify', $organization), ['fingerprint' => $organization->controlledFingerprint()]],
        'refuser' => [route('admin.organizations.reject', $organization), ['reason' => 'Motif']],
        'suspendre' => [route('admin.organizations.suspend', $organization), ['reason' => 'Motif']],
        'réactiver' => [route('admin.organizations.reactivate', $organization), []],
        'accepter une pièce' => [route('admin.organizations.documents.accept', $piece), []],
        'refuser une pièce' => [route('admin.organizations.documents.reject', $piece), ['reason' => 'Motif']],
    ];
}

/** Structures du jeu d'essai, dans l'ordre de la page. */
function listed(string $query, array $names): array
{
    $html = test()->get('/admin/chargeurs'.$query)->assertOk()->getContent();

    return collect($names)->filter(fn ($name) => str_contains($html, '>'.$name.'</a>'))->sortBy(fn ($name) => strpos($html, '>'.$name.'</a>'))->values()->all();
}

test('seul un agent des comptes ouvre le module et décide', function (?StaffRole $role) {
    $organization = structure('Structure Exemple');
    $document = pieceOf($organization);
    $this->actingAs($role ? confirmedAgent($role) : User::factory()->inOrganization($organization)->create());

    $this->get('/admin/chargeurs')->assertForbidden();
    $this->get(route('admin.organizations.show', $organization))->assertForbidden();
    foreach (structureWrites($organization, $document) as [$url, $data]) {
        $this->post($url, $data)->assertForbidden();
    }
    expect($organization->fresh()->verification_status)->toBe(VerificationStatus::Pending)->and($document->fresh()->status)->toBe(ReviewStatus::Pending);
})->with([...collect(StaffRole::cases())->reject(fn ($role) => in_array($role, [StaffRole::SuperAdmin, StaffRole::AccountOfficer], true))->mapWithKeys(fn ($role) => [$role->value => [$role]])->all(), 'chargeur' => [null]]);

test('la file montre les structures en attente d’abord, les plus anciennes en tête', function () {
    $names = ['Ancienne vérifiée', 'Nouvelle', 'Ancienne', 'Renvoyée'];
    structure('Ancienne vérifiée', VerificationStatus::Verified, ['created_at' => now()->subYear()]);
    structure('Nouvelle', attributes: ['created_at' => now()->subDays(2)]);
    structure('Ancienne', attributes: ['created_at' => now()->subDays(5)]);
    // Inscrite il y a longtemps, mais renvoyée hier : son attente commence hier.
    $resent = structure('Renvoyée', VerificationStatus::Rejected, ['created_at' => now()->subMonths(6)]);
    $this->travel(-1)->days();
    $resent->transitionTo(VerificationStatus::Pending);
    $this->travelBack();
    accountOfficer();

    expect(listed('', $names))->toBe(['Ancienne', 'Nouvelle', 'Renvoyée', 'Ancienne vérifiée'])
        ->and(listed('?tri=legal_name&sens=desc', $names))->toBe(['Renvoyée', 'Nouvelle', 'Ancienne vérifiée', 'Ancienne'])
        ->and(listed('?statut=verified', $names))->toBe(['Ancienne vérifiée'])
        ->and(listed('?statut=inconnu&tri=mot&q[]=x', $names))->toHaveCount(4);

    $this->get('/admin')->assertSeeHtml('data-queue="organizations">3<')->assertSeeHtml('href="'.route('admin.organizations.index').'"');
    $this->get(route('admin.organizations.show', Organization::query()->where('legal_name', 'Ancienne')->sole()))
        ->assertSeeHtml('href="'.route('admin.organizations.show', Organization::query()->where('legal_name', 'Nouvelle')->sole()).'"');
});

test('la recherche porte sur la raison sociale, les numéros et les membres', function (string $term, array $expected) {
    $first = structure('Cacao_Exemple', attributes: ['ncc' => 'TEST-111 A', 'rccm' => 'RCCM-AAA']);
    $second = structure('Transit Exemple', attributes: ['ncc' => 'TEST-222 B', 'rccm' => 'RCCM-BBB']);
    User::factory()->inOrganization($first)->create(['name' => 'Awa Exemple', 'email' => 'awa_e@example.com']);
    User::factory()->inOrganization($second)->create(['name' => 'Koffi Exemple', 'email' => 'koffi@example.com']);
    accountOfficer();

    expect(listed('?q='.urlencode($term), ['Cacao_Exemple', 'Transit Exemple']))->toBe($expected);
})->with([
    'raison sociale' => ['cacao', ['Cacao_Exemple']],
    'NCC avec espace' => ['test-222 b', ['Transit Exemple']],
    'RCCM' => ['RCCM-AAA', ['Cacao_Exemple']],
    'nom d’un membre' => ['Koffi', ['Transit Exemple']],
    'e-mail d’un membre' => ['awa_e@', ['Cacao_Exemple']],
    'caractère spécial' => ['o_e', ['Cacao_Exemple']],
    'rien' => ['introuvable', []],
]);

test('les pièces à contrôler se filtrent, y compris sur une structure déjà vérifiée', function () {
    $verified = structure('Vérifiée avec pièce', VerificationStatus::Verified);
    pieceOf($verified);
    pieceOf(structure('En attente avec pièce'));
    pieceOf(structure('Pièce acceptée'), ReviewStatus::Accepted);
    pieceOf(structure('Suspendue avec pièce', VerificationStatus::Suspended)); // pas contrôlable pendant la suspension
    accountOfficer();

    expect(listed('?pieces=a-controler', ['Vérifiée avec pièce', 'En attente avec pièce', 'Pièce acceptée', 'Suspendue avec pièce']))
        ->toBe(['En attente avec pièce', 'Vérifiée avec pièce']);
    $this->get('/admin/chargeurs')->assertSee('1 structure déjà vérifiée a des pièces à contrôler.');
    $this->get(route('admin.organizations.show', $verified))->assertSee('1 pièce ajoutée à contrôler. La structure est déjà vérifiée');
});

test('la fiche montre les informations utiles, sans aucun jeton', function () {
    $organization = structure('Structure Exemple');
    pieceOf($organization, ReviewStatus::Rejected, ['original_name' => 'ncc-exemple.pdf', 'comment' => 'Illisible']);
    User::factory()->inOrganization($organization, OrganizationRole::Manager)->create(['name' => 'Koffi Exemple', 'email' => 'koffi@example.com']);
    $open = OrganizationInvitation::factory()->for($organization)->withToken('jeton-secret')->create(['email' => 'invite@example.com']);
    OrganizationInvitation::factory()->for($organization)->create(['email' => 'expiree@example.com', 'expires_at' => now()->subDay()]);
    OrganizationInvitation::factory()->for($organization)->create(['email' => 'annulee@example.com', 'cancelled_at' => now()]);
    BscRequest::factory()->for($organization)->create(['status' => BscStatus::Submitted]);
    BscRequest::factory()->for($organization)->create(['status' => BscStatus::Draft]);
    $organization->logActivity('organization.updated', ['fields' => ['phone', 'champ_secret']]);
    accountOfficer();

    $this->get(route('admin.organizations.show', $organization))->assertOk()
        ->assertSee([$organization->ncc, $organization->rccm, 'ncc-exemple.pdf', 'Commentaire : Illisible', 'Koffi Exemple', 'koffi@example.com', 'Gestionnaire', 'invite@example.com', 'Champs modifiés : téléphone'])
        ->assertDontSee(['expiree@example.com', 'annulee@example.com', 'jeton-secret', $open->token_hash, 'champ_secret'])
        ->assertViewHas('files', fn (array $files) => $files['BSC'] === 1);
});

test('une pièce est acceptée, puis refusée avec un motif transmis au chargeur', function () {
    $organization = structure('Structure Exemple');
    $owner = User::factory()->inOrganization($organization)->create();
    $document = pieceOf($organization, attributes: ['kind' => OrganizationDocumentKind::Rccm]);
    $officer = accountOfficer();
    $writes = structureWrites($organization, $document);
    $page = route('admin.organizations.show', $organization);

    $this->post($writes['accepter une pièce'][0])->assertRedirect($page)->assertSessionHas('success');
    expect($document->fresh())->status->toBe(ReviewStatus::Accepted)->reviewed_by->toBe($officer->id);

    $this->from($page)->post($writes['refuser une pièce'][0], ['reason' => '  ', '_action' => "reject-{$document->uuid}"])->assertRedirect($page);
    expect($document->fresh()->status)->toBe(ReviewStatus::Accepted);
    $this->get($page)->assertSeeHtml('id="action-reject-'.$document->uuid.'-error"')->assertSee('aux titulaires et gestionnaires');

    $this->post($writes['refuser une pièce'][0], ['reason' => 'Document illisible'])->assertRedirect($page)->assertSessionHas('success');
    expect($document->fresh())->status->toBe(ReviewStatus::Rejected)->comment->toBe('Document illisible');
    Notification::assertSentTo($owner, OrganizationDocumentRefused::class, fn ($notification) => $notification->reason === 'Document illisible');
    $this->get($page)->assertSee(['Commentaire : Document illisible', 'Pièce refusée', 'Pièce : RCCM']);
});

test('une pièce d’une autre structure est introuvable, une pièce retirée est signalée', function () {
    $organization = structure('Structure Exemple');
    $foreign = pieceOf(structure('Autre structure'));
    $removed = pieceOf($organization);
    $removed->delete();
    accountOfficer();

    foreach (['accepter une pièce', 'refuser une pièce'] as $write) {
        $this->post(...structureWrites($organization, $foreign)[$write])->assertNotFound();
        $this->post(...structureWrites($organization, $removed)[$write])->assertRedirect(route('admin.organizations.show', $organization))
            ->assertSessionHas('error', fn ($text) => str_contains($text, 'retiré ou remplacé'));
    }
    expect($foreign->fresh()->status)->toBe(ReviewStatus::Pending)->and(OrganizationDocument::withTrashed()->find($removed->id)->status)->toBe(ReviewStatus::Pending);
});

test('une structure est vérifiée, et ses membres prévenus', function () {
    $organization = structure('Structure Exemple');
    $member = User::factory()->inOrganization($organization, OrganizationRole::Agent)->create();
    pieceOf($organization, ReviewStatus::Accepted);
    $officer = accountOfficer();
    $page = route('admin.organizations.show', $organization);

    $this->get('/admin')->assertSeeHtml('data-queue="organizations">1<');
    $html = $this->get($page)->assertDontSee('Aucune pièce n’est jointe')->getContent();
    expect(preg_match('/name="fingerprint" value="([0-9a-f]{64})"/', $html, $match))->toBe(1);

    $this->post(route('admin.organizations.verify', $organization), ['fingerprint' => $match[1]])->assertRedirect($page)->assertSessionHas('success');
    expect($organization->fresh())->verification_status->toBe(VerificationStatus::Verified)->verified_by->toBe($officer->id);
    Notification::assertSentTo($member, OrganizationStatusUpdated::class);
    // Le badge suit aussitôt, sans attendre la fin du cache.
    $this->get($page)->assertDontSeeHtml('data-queue="organizations"')->assertSeeHtml('data-dialog-open="action-suspend"')->assertDontSeeHtml('data-dialog-open="action-verify"');
});

test('une vérification sur une page périmée ou sans empreinte est refusée', function (?string $sent) {
    $organization = structure('Structure Exemple');
    $payload = $sent === 'ancienne' ? ['fingerprint' => $organization->controlledFingerprint()] : ['fingerprint' => $sent === null ? null : [$sent]];
    $organization->forceFill(['ncc' => 'TEST-MODIFIE'])->save();
    accountOfficer();

    $this->post(route('admin.organizations.verify', $organization), $payload)
        ->assertRedirect(route('admin.organizations.show', $organization))->assertSessionHas('error', __('domain.organization_outdated'));
    expect($organization->fresh()->verification_status)->toBe(VerificationStatus::Pending);
})->with([
    'périmée' => ['ancienne'],
    'absente' => [null],
    'illisible' => ['x'],
]);

test('une pièce à contrôler ou refusée bloque la vérification, et la fiche dit pourquoi', function (ReviewStatus $status, string $message) {
    $organization = structure('Structure Exemple');
    $document = pieceOf($organization, $status);
    accountOfficer();

    $this->get(route('admin.organizations.show', $organization))->assertSee($message)->assertDontSeeHtml('data-dialog-open="action-verify"')->assertSeeHtml('data-dialog-open="action-reject"');
    $this->post(...structureWrites($organization, $document)['vérifier'])->assertSessionHas('error', fn ($text) => str_contains($text, $message));
    expect($organization->fresh()->verification_status)->toBe(VerificationStatus::Pending);
})->with([[ReviewStatus::Pending, 'des pièces restent à contrôler'], [ReviewStatus::Rejected, 'remplacer ou retirer les pièces refusées']]);

test('une structure sans pièce reste vérifiable, avec un avertissement', function () {
    $organization = structure('Structure Exemple');
    accountOfficer();

    $this->get(route('admin.organizations.show', $organization))->assertSee('Aucune pièce n’est jointe à cette structure')
        ->assertSee('rien ne prouve ici les informations déclarées')->assertSeeHtml('data-dialog-open="action-verify"');
    $this->post(route('admin.organizations.verify', $organization), ['fingerprint' => $organization->controlledFingerprint()])->assertSessionHas('success');
    expect($organization->fresh()->verification_status)->toBe(VerificationStatus::Verified);
});

test('refuser et suspendre exigent un motif, transmis aux membres', function (string $write, string $key, VerificationStatus $from, VerificationStatus $to) {
    $organization = structure('Structure Exemple', $from);
    $member = User::factory()->inOrganization($organization, OrganizationRole::Agent)->create();
    accountOfficer();
    [$url] = structureWrites($organization, pieceOf($organization, ReviewStatus::Accepted))[$write];
    $page = route('admin.organizations.show', $organization);

    $this->from($page)->post($url, ['reason' => '', '_action' => $key])->assertRedirect($page);
    expect($organization->fresh()->verification_status)->toBe($from);
    Notification::assertNothingSent();
    expect($this->get($page)->assertSee(['à tous les membres actifs', 'Le champ motif est obligatoire.'])->getContent())->toMatch('/<dialog id="action-'.$key.'"[^>]*data-dialog-auto/');

    $this->post($url, ['reason' => 'Motif précis'])->assertRedirect($page)->assertSessionHas('success');
    expect($organization->fresh()->verification_status)->toBe($to)->and($organization->statusHistories()->first()->comment)->toBe('Motif précis');
    Notification::assertSentTo($member, OrganizationStatusUpdated::class, fn ($notification) => $notification->reason === 'Motif précis');
    $this->get($page)->assertSee('Motif : Motif précis');
})->with([
    ['refuser', 'reject', VerificationStatus::Pending, VerificationStatus::Rejected],
    ['suspendre', 'suspend', VerificationStatus::Verified, VerificationStatus::Suspended],
]);

test('une structure suspendue est réactivée', function () {
    $organization = structure('Structure Exemple', VerificationStatus::Suspended);
    pieceOf($organization);
    accountOfficer();

    $this->get(route('admin.organizations.show', $organization))->assertSee('Les pièces ne se contrôlent pas')
        ->assertSeeHtml('data-dialog-open="action-reactivate"')->assertDontSeeHtml('data-dialog-open="action-verify"');
    $this->post(route('admin.organizations.reactivate', $organization))->assertSessionHas('success');
    expect($organization->fresh()->verification_status)->toBe(VerificationStatus::Verified);
});

test('une décision impossible dans le statut actuel est refusée avec un message', function (VerificationStatus $status, string $write) {
    $organization = structure('Structure Exemple', $status);
    $document = pieceOf($organization, ReviewStatus::Accepted);
    accountOfficer();

    $this->post(...structureWrites($organization, $document)[$write])->assertRedirect(route('admin.organizations.show', $organization))->assertSessionHas('error');
    expect($organization->fresh()->verification_status)->toBe($status)->and($document->fresh()->status)->toBe(ReviewStatus::Accepted)
        ->and(ActivityLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    [VerificationStatus::Verified, 'refuser'],
    [VerificationStatus::Pending, 'suspendre'],
    [VerificationStatus::Pending, 'réactiver'],
    [VerificationStatus::Suspended, 'vérifier'],
    [VerificationStatus::Rejected, 'vérifier'],
    [VerificationStatus::Verified, 'refuser une pièce'],
]);

test('une structure revenue en vérification montre les champs modifiés et les pièces à relire', function () {
    $organization = structure('Ancien nom', VerificationStatus::Verified);
    $owner = User::factory()->inOrganization($organization)->create();
    $piece = pieceOf($organization, ReviewStatus::Accepted, ['reviewed_at' => now()->subMonth()]);
    app(ChangeOrganizationIdentity::class)->handle($organization, $owner, [
        'legal_name' => 'Nouveau nom', 'profile' => $organization->profile->value, 'ncc' => $organization->ncc, 'rccm' => 'TEST-NOUVEAU', 'reverification_accepted' => true,
    ]);
    accountOfficer();
    $page = route('admin.organizations.show', $organization);

    $html = $this->get($page)->assertSee(['Structure déjà vérifiée, revenue en vérification', 'Modifié par le chargeur : raison sociale, RCCM.', 'à relire'])->assertSee('Vérification impossible')->assertSee('Pièce à contrôler de nouveau')->assertDontSee('action-verify')->getContent();
    expect(substr_count($html, '>Modifié</span>'))->toBe(2);

    $verify = fn () => $this->post(route('admin.organizations.verify', $organization), ['fingerprint' => $organization->fresh()->controlledFingerprint()]);
    $verify()->assertSessionHas('error');
    $this->post(route('admin.organizations.documents.accept', ['organization' => $organization, 'document' => $piece]))->assertSessionHas('success');
    $verify()->assertSessionHas('success');
    $this->get($page)->assertDontSee('revenue en vérification')->assertDontSeeHtml('>Modifié</span>');
});

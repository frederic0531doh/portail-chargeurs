<?php

use App\Actions\Organization\ChangeOrganizationIdentity;
use App\Actions\Organization\RejectOrganization;
use App\Actions\Organization\ResubmitOrganization;
use App\Actions\Organization\ReviewOrganizationDocument;
use App\Actions\Organization\UpdateOrganizationContact;
use App\Actions\Organization\VerifyOrganization;
use App\Enums\OrganizationRole;
use App\Enums\ReviewStatus;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\OrganizationDocument;
use App\Models\User;
use App\Notifications\Organization\OrganizationToReview;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->officer = User::factory()->staff(StaffRole::AccountOfficer)->create();
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Avant SA', 'ncc' => 'NCC-1', 'rccm' => 'R-1', 'verified_by' => $this->officer->id]);
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->manager = User::factory()->inOrganization($this->organization, OrganizationRole::Manager)->create();
    $this->member = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
});

/** @return array<string, mixed> */
function identity(array $data = []): array
{
    return ['legal_name' => 'Avant SA', 'profile' => 'importer', 'ncc' => 'NCC-1', 'rccm' => 'R-1', 'reverification_accepted' => true, ...$data];
}

test('les coordonnées changent sans nouvelle vérification, et rien d’autre avec elles', function () {
    app(UpdateOrganizationContact::class)->handle($this->organization, $this->manager, [
        'address' => 'Zone 4', 'city' => 'Abidjan', 'email' => 'Contact@Example.com', 'legal_name' => 'Pirate', 'ncc' => 'PIRATE', 'verification_status' => 'verified',
    ]);

    expect($this->organization->fresh())->address->toBe('Zone 4')->email->toBe('contact@example.com')->legal_name->toBe('Avant SA')->ncc->toBe('NCC-1')
        ->verification_status->toBe(VerificationStatus::Verified);

    $log = ActivityLog::query()->where('action', 'organization.updated')->sole();
    expect($log->changes)->toBe(['fields' => ['address', 'city', 'email']]);
});

test('changer une information contrôlée fait repasser la structure en vérification', function () {
    Notification::fake();
    expect($this->owner->can('submit', $this->organization))->toBeTrue();

    app(ChangeOrganizationIdentity::class)->handle($this->organization, $this->owner, identity(['ncc' => 'ncc 2']));

    expect($this->organization->fresh())->verification_status->toBe(VerificationStatus::Pending)->ncc->toBe('NCC2')->verified_at->toBeNull()->verified_by->toBeNull()
        ->and($this->owner->can('submit', $this->organization->fresh()))->toBeFalse()
        ->and($this->organization->statusHistories()->sole())->from->toBe('verified')->to->toBe('pending')
        ->and(ActivityLog::query()->where('action', 'organization.updated')->sole()->changes)->toBe(['fields' => ['ncc']]);
    Notification::assertSentTo($this->officer, OrganizationToReview::class);

    // Figée pendant le contrôle.
    expect(fn () => app(ChangeOrganizationIdentity::class)->handle($this->organization, $this->owner, identity(['ncc' => 'NCC-3'])))->toThrow(ActionRefused::class)
        ->and($this->organization->fresh()->ncc)->toBe('NCC2');
});

test('les pièces acceptées sont à contrôler de nouveau si une information contrôlée change, et seulement alors', function (bool $resubmitted, array $data, bool $reopened) {
    Notification::fake();
    $piece = fn (Organization $organization, ReviewStatus $status) => OrganizationDocument::factory()->for($organization)
        ->create(['status' => $status, 'reviewed_by' => $this->officer->id, 'reviewed_at' => now()->subDay()]);
    [$accepted, $refused, $other] = [$piece($this->organization, ReviewStatus::Accepted), $piece($this->organization, ReviewStatus::Rejected), $piece(Organization::factory()->create(), ReviewStatus::Accepted)];

    if ($resubmitted) {
        $this->organization->forceFill(['verification_status' => VerificationStatus::Rejected])->save();
        app(ResubmitOrganization::class)->handle($this->organization, $this->owner, identity($data));
    } else {
        app(ChangeOrganizationIdentity::class)->handle($this->organization, $this->owner, identity($data));
    }

    expect($accepted->fresh())->status->toBe($reopened ? ReviewStatus::Pending : ReviewStatus::Accepted)->reviewed_at->not->toBeNull()
        ->and($refused->fresh()->status)->toBe(ReviewStatus::Rejected)->and($other->fresh()->status)->toBe(ReviewStatus::Accepted)
        ->and($accepted->statusHistories()->count())->toBe($reopened ? 1 : 0);

    if ($reopened) {
        $refused->delete();
        $verify = fn () => app(VerifyOrganization::class)->handle($this->organization->fresh(), $this->officer, $this->organization->fresh()->controlledFingerprint());
        expect($verify)->toThrow(ActionRefused::class);

        app(ReviewOrganizationDocument::class)->handle($accepted->fresh(), $this->officer, ReviewStatus::Accepted);
        expect($verify()->isVerified())->toBeTrue();
    }
})->with([
    'NCC' => [false, ['ncc' => 'NCC-2'], true],
    'raison sociale' => [false, ['legal_name' => 'Après SA'], true],
    'aucun changement' => [false, ['ncc' => 'ncc-1'], false],
    'renvoi avec changement' => [true, ['rccm' => 'R-2'], true],
    'renvoi sans changement' => [true, [], false],
]);

test('sans confirmation, ou avec le NCC d’une autre structure, rien ne change', function (array $data, string $field) {
    Organization::factory()->create(['ncc' => 'PRIS']);

    expect(fn () => app(ChangeOrganizationIdentity::class)->handle($this->organization, $this->owner, identity($data)))
        ->toThrow(fn (ValidationException $e) => expect(array_keys($e->errors()))->toBe([$field]))
        ->and($this->organization->fresh())->legal_name->toBe('Avant SA')->verification_status->toBe(VerificationStatus::Verified);
})->with([
    'sans confirmation' => [['legal_name' => 'Après SA', 'reverification_accepted' => false], 'reverification_accepted'],
    'NCC pris' => [['ncc' => 'pris'], 'ncc'],
]);

test('un envoi sans changement laisse la structure vérifiée', function () {
    app(ChangeOrganizationIdentity::class)->handle($this->organization, $this->owner, identity(['ncc' => 'ncc-1']));

    expect($this->organization->fresh())->verification_status->toBe(VerificationStatus::Verified)->verified_at->not->toBeNull();
});

test('droits de modification selon le rôle et la suspension', function () {
    $stranger = User::factory()->inOrganization()->create();

    foreach ([[$this->owner, true, true], [$this->manager, true, false], [$this->member, false, false], [$stranger, false, false], [$this->officer, false, false]] as [$user, $contact, $identity]) {
        expect($user->can('updateContact', $this->organization))->toBe($contact)->and($user->can('changeIdentity', $this->organization))->toBe($identity);
    }

    $this->organization->forceFill(['verification_status' => VerificationStatus::Suspended])->save();
    expect(fn () => app(ChangeOrganizationIdentity::class)->handle($this->organization, $this->owner, identity(['ncc' => 'NCC-2'])))->toThrow(AuthorizationException::class)
        ->and(fn () => app(UpdateOrganizationContact::class)->handle($this->organization, $this->owner, ['city' => 'Man']))->toThrow(AuthorizationException::class);
});

test('le renvoi après refus ne contourne pas le changement d’une structure vérifiée', function () {
    expect(fn () => app(ResubmitOrganization::class)->handle($this->organization, $this->manager, identity(['legal_name' => 'Après SA'])))->toThrow(InvalidTransition::class)
        ->and($this->organization->fresh())->legal_name->toBe('Avant SA')->verification_status->toBe(VerificationStatus::Verified);
});

test('un agent ne valide pas des informations changées depuis l’ouverture de sa page', function () {
    $pending = Organization::factory()->create();
    $shipper = User::factory()->inOrganization($pending)->create();
    $read = $pending->fresh()->controlledFingerprint();

    app(RejectOrganization::class)->handle($pending, $this->officer, 'RCCM illisible');
    app(ResubmitOrganization::class)->handle($pending, $shipper, ['legal_name' => 'Autre SA', 'profile' => 'importer', 'ncc' => 'NCC-9', 'rccm' => 'R-9']);

    expect(fn () => app(VerifyOrganization::class)->handle($pending, $this->officer, $read))->toThrow(ActionRefused::class)
        ->and($pending->fresh()->verification_status)->toBe(VerificationStatus::Pending);

    app(VerifyOrganization::class)->handle($pending, $this->officer, $pending->fresh()->controlledFingerprint());
    expect($pending->fresh()->isVerified())->toBeTrue();
});

<?php

use App\Actions\Organization\AddOrganizationDocument;
use App\Actions\Organization\RemoveOrganizationDocument;
use App\Actions\Organization\ReviewOrganizationDocument;
use App\Enums\OrganizationDocumentKind;
use App\Enums\OrganizationRole;
use App\Enums\ReviewStatus;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Exceptions\ActionRefused;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\OrganizationDocument;
use App\Models\User;
use App\Notifications\Organization\OrganizationDocumentRefused;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');
    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->manager = User::factory()->inOrganization($this->organization, OrganizationRole::Manager)->create();
    $this->member = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    $this->officer = User::factory()->staff(StaffRole::AccountOfficer)->create();
});

function addPiece(Organization $organization, User $user, string $name = 'rccm.pdf'): OrganizationDocument
{
    return app(AddOrganizationDocument::class)->handle($organization, $user, OrganizationDocumentKind::Rccm, uploadOf($name));
}

function setStatus(Organization $organization, VerificationStatus $status): void
{
    $organization->forceFill(['verification_status' => $status])->save();
}

test('une pièce est rangée sur le disque privé, sous un nom assaini, avec son type réel', function () {
    $document = app(AddOrganizationDocument::class)->handle($this->organization, $this->manager, OrganizationDocumentKind::IdRepresentative, uploadOf('../../pièce<1>.PNG', pngBytes(), 'application/pdf'));

    expect($document->fresh())->status->toBe(ReviewStatus::Pending)->mime_type->toBe('image/png')->size->toBe(strlen(pngBytes()))
        ->original_name->toBe('pièce 1.png')->path->toStartWith("organizations/{$this->organization->uuid}/")->not->toContain('pièce');
    Storage::disk('private')->assertExists($document->path);

    $log = ActivityLog::query()->where('action', 'organization.document_added')->sole();
    expect($log->changes)->toBe(['kind' => 'id_representative', 'replaced' => false]);
});

test('un faux PDF et un fichier trop lourd sont refusés sans rien enregistrer', function () {
    config(['portail.organization.max_document_kb' => 1]);

    foreach ([uploadOf('faux.pdf', '<?php echo 1;'), uploadOf('lourd.pdf', PDF_BYTES.str_repeat('a', 2048))] as $file) {
        expect(fn () => app(AddOrganizationDocument::class)->handle($this->organization, $this->owner, OrganizationDocumentKind::Ncc, $file))->toThrow(ValidationException::class);
    }

    expect(OrganizationDocument::query()->count())->toBe(0)->and(Storage::disk('private')->allFiles())->toBe([]);
});

test('une pièce refusée est remplacée : même type, nouvelle pièce à vérifier, ancien fichier conservé', function () {
    $old = addPiece($this->organization, $this->owner);
    app(ReviewOrganizationDocument::class)->handle($old, $this->officer, ReviewStatus::Rejected, 'Illisible');

    $new = app(AddOrganizationDocument::class)->replace($old, $this->owner, uploadOf('net.pdf'));

    expect($new)->kind->toBe(OrganizationDocumentKind::Rccm)->status->toBe(ReviewStatus::Pending)->comment->toBeNull()
        ->and($this->organization->documents()->pluck('id')->all())->toBe([$new->id])
        ->and($old->fresh()->trashed())->toBeTrue();
    Storage::disk('private')->assertExists($old->path);
});

test('une pièce acceptée ne se retire ni ne se remplace, et le fichier proposé n’est pas gardé', function () {
    $document = addPiece($this->organization, $this->owner);
    $stale = $document->fresh();
    app(ReviewOrganizationDocument::class)->handle($document, $this->officer, ReviewStatus::Accepted);

    expect(fn () => app(RemoveOrganizationDocument::class)->handle($stale, $this->owner))->toThrow(ActionRefused::class)
        ->and(fn () => app(AddOrganizationDocument::class)->replace($stale, $this->owner, uploadOf('autre.pdf')))->toThrow(ActionRefused::class)
        ->and($document->fresh()->trashed())->toBeFalse()->and(Storage::disk('private')->allFiles())->toHaveCount(1);
});

test('le nombre de pièces est limité ; remplacer reste possible à la limite', function () {
    config(['portail.organization.max_documents' => 1]);
    $document = addPiece($this->organization, $this->owner);

    expect(fn () => addPiece($this->organization, $this->owner))->toThrow(ActionRefused::class)
        ->and(Storage::disk('private')->allFiles())->toHaveCount(1);

    app(AddOrganizationDocument::class)->replace($document, $this->owner, uploadOf('autre.pdf'));
    expect($this->organization->documents()->count())->toBe(1);
});

test('droits sur les pièces : titulaire et gestionnaire, sauf pendant une suspension', function () {
    $document = addPiece($this->organization, $this->owner);
    $stranger = User::factory()->inOrganization()->create();

    foreach ([[$this->owner, true, true], [$this->manager, true, true], [$this->member, false, false], [$stranger, false, false], [$this->officer, true, false]] as [$user, $view, $delete]) {
        expect($user->can('view', $document))->toBe($view)->and($user->can('delete', $document))->toBe($delete);
    }

    expect(fn () => addPiece($this->organization, $this->member))->toThrow(AuthorizationException::class)
        ->and(Gate::forUser($stranger)->inspect('view', $document)->status())->toBe(404);

    setStatus($this->organization, VerificationStatus::Suspended);
    expect(fn () => addPiece($this->organization, $this->owner))->toThrow(AuthorizationException::class)
        ->and(fn () => app(RemoveOrganizationDocument::class)->handle($document, $this->owner))->toThrow(AuthorizationException::class);
});

test('un refus exige un motif, est inscrit à l’historique et prévient ceux qui voient les pièces', function () {
    $document = addPiece($this->organization, $this->owner);
    Notification::fake();

    expect(fn () => app(ReviewOrganizationDocument::class)->handle($document, $this->officer, ReviewStatus::Rejected, '  '))->toThrow(ValidationException::class);
    app(ReviewOrganizationDocument::class)->handle($document, $this->officer, ReviewStatus::Rejected, 'Document illisible');

    expect($document->fresh())->status->toBe(ReviewStatus::Rejected)->comment->toBe('Document illisible')
        ->reviewed_by->toBe($this->officer->id)->reviewed_at->not->toBeNull()
        ->and($document->statusHistories()->sole()->comment)->toBe('Document illisible')
        ->and(ActivityLog::query()->where('action', 'organization_document.rejected')->sole()->changes)->toBe(['from' => 'pending', 'to' => 'rejected']);

    Notification::assertSentTo([$this->owner, $this->manager], OrganizationDocumentRefused::class,
        fn ($notification, $channels, $user) => str_contains($notification->toArray($user)['body'], 'RCCM') && $notification->toArray($user)['reason'] === 'Document illisible');
    Notification::assertNotSentTo($this->member, OrganizationDocumentRefused::class);

    // Erreur corrigée avant la décision sur la structure : le motif disparaît, personne n'est prévenu.
    app(ReviewOrganizationDocument::class)->handle($document, $this->officer, ReviewStatus::Accepted);
    expect($document->fresh()->comment)->toBeNull();
    Notification::assertSentToTimes($this->owner, OrganizationDocumentRefused::class, 1);
});

test('après la vérification, seule une nouvelle pièce se contrôle', function () {
    $seen = addPiece($this->organization, $this->owner);
    app(ReviewOrganizationDocument::class)->handle($seen, $this->officer, ReviewStatus::Accepted);
    setStatus($this->organization, VerificationStatus::Verified);
    $new = addPiece($this->organization, $this->owner);

    expect($this->officer->can('review', $seen->fresh()))->toBeFalse()->and($this->officer->can('review', $new->fresh()))->toBeTrue()
        ->and(fn () => app(ReviewOrganizationDocument::class)->handle($seen, $this->officer, ReviewStatus::Rejected, 'x'))->toThrow(ActionRefused::class);

    app(ReviewOrganizationDocument::class)->handle($new, $this->officer, ReviewStatus::Accepted);
    expect($new->fresh()->status)->toBe(ReviewStatus::Accepted);

    setStatus($this->organization, VerificationStatus::Rejected);
    $late = addPiece($this->organization, $this->owner);
    expect(fn () => app(ReviewOrganizationDocument::class)->handle($late, $this->officer, ReviewStatus::Accepted))->toThrow(ActionRefused::class);
});

test('seul un gestionnaire des comptes contrôle une pièce', function () {
    $document = addPiece($this->organization, $this->owner);

    foreach ([$this->owner, User::factory()->staff(StaffRole::BscOfficer)->create()] as $user) {
        expect(fn () => app(ReviewOrganizationDocument::class)->handle($document, $user, ReviewStatus::Accepted))->toThrow(AuthorizationException::class);
    }
});

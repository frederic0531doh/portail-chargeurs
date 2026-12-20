<?php

use App\Actions\Organization\AddOrganizationDocument;
use App\Actions\Organization\ReactivateOrganization;
use App\Actions\Organization\RemoveOrganizationDocument;
use App\Actions\Organization\ReviewOrganizationDocument;
use App\Actions\Organization\VerifyOrganization;
use App\Enums\OrganizationDocumentKind as Kind;
use App\Enums\ReviewStatus;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Exceptions\ActionRefused;
use App\Models\Organization;
use App\Models\OrganizationDocument;
use App\Models\User;
use App\Support\Organization\VerificationBlocker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    Storage::fake('private');
    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->officer = User::factory()->staff(StaffRole::AccountOfficer)->create();
    $this->add = fn (Kind $kind = Kind::Rccm) => app(AddOrganizationDocument::class)->handle($this->organization, $this->owner, $kind, uploadOf('piece.pdf'));
    $this->accept = fn (OrganizationDocument $document) => app(ReviewOrganizationDocument::class)->handle($document, $this->officer, ReviewStatus::Accepted);
    $this->refuse = fn (OrganizationDocument $document) => app(ReviewOrganizationDocument::class)->handle($document, $this->officer, ReviewStatus::Rejected, 'Illisible');
    // Code du refus, identique avant le clic et dans l'action ; null : la structure a été vérifiée.
    $this->verify = function (): ?string {
        $shown = VerificationBlocker::for($this->organization->fresh())?->errorCode;
        $code = null;

        try {
            app(VerifyOrganization::class)->handle($this->organization->fresh(), $this->officer);
        } catch (ActionRefused $e) {
            $code = $e->errorCode;
            expect($e->getStatusCode())->toBe(409);
        }

        expect($shown)->toBe($code)->and($this->organization->fresh()->isVerified())->toBe($code === null);

        return $code;
    };
});

test('une structure sans pièce, ou dont toutes les pièces sont acceptées, est vérifiée', function (int $pieces) {
    for ($i = 0; $i < $pieces; $i++) {
        ($this->accept)(($this->add)());
    }

    expect(($this->verify)())->toBeNull();
})->with([0, 2]);

test('une pièce à contrôler bloque, et le message la nomme', function () {
    ($this->accept)(($this->add)(Kind::Ncc));
    ($this->add)();

    expect(($this->verify)())->toBe('organization.documents_not_reviewed')
        ->and(VerificationBlocker::for($this->organization->fresh())->getMessage())->toContain(Kind::Rccm->label())->not->toContain(Kind::Ncc->label());
});

test('une pièce refusée bloque jusqu’à son retrait', function () {
    $document = ($this->refuse)(($this->add)());
    expect(($this->verify)())->toBe('organization.documents_rejected');

    app(RemoveOrganizationDocument::class)->handle($document, $this->owner);
    expect(($this->verify)())->toBeNull();
});

test('une pièce refusée puis remplacée ne bloque plus une fois la nouvelle acceptée', function () {
    $new = app(AddOrganizationDocument::class)->replace(($this->refuse)(($this->add)()), $this->owner, uploadOf('net.pdf'));
    expect(($this->verify)())->toBe('organization.documents_not_reviewed');

    ($this->accept)($new);
    expect(($this->verify)())->toBeNull();
});

test('une pièce du même type ajoutée après le refus vaut remplacement, et elle est contrôlée à son tour', function () {
    ($this->refuse)(($this->add)());
    $new = ($this->add)();
    expect(($this->verify)())->toBe('organization.documents_not_reviewed');

    ($this->refuse)($new);
    expect(($this->verify)())->toBe('organization.documents_rejected');

    app(RemoveOrganizationDocument::class)->handle($new, $this->owner);
    expect(($this->verify)())->toBe('organization.documents_rejected'); // la première n'est plus remplacée

    ($this->accept)(($this->add)());
    expect(($this->verify)())->toBeNull();
});

test('ne valent pas remplacement : un autre type, une pièce envoyée avant le refus, une « autre » pièce', function (Closure $prepare) {
    $prepare->call($this);

    expect(($this->verify)())->toBe('organization.documents_rejected');
})->with([
    'autre type' => [function () {
        ($this->refuse)(($this->add)());
        ($this->accept)(($this->add)(Kind::Ncc));
    }],
    'même type, envoyée avant le refus' => [function () {
        [$first, $second] = [($this->add)(), ($this->add)()];
        $this->travel(1)->minutes();
        ($this->refuse)($first);
        ($this->accept)($second);
    }],
    'type « autre »' => [function () {
        ($this->refuse)(($this->add)(Kind::Other));
        ($this->accept)(($this->add)(Kind::Other));
    }],
]);

test('une structure suspendue se réactive même avec une pièce à contrôler', function () {
    ($this->add)();
    $this->organization->forceFill(['verification_status' => VerificationStatus::Suspended])->save();

    expect(app(ReactivateOrganization::class)->handle($this->organization->fresh(), $this->officer)->isVerified())->toBeTrue();
});

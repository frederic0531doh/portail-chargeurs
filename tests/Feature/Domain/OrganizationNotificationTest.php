<?php

use App\Actions\Organization\ReactivateOrganization;
use App\Actions\Organization\RejectOrganization;
use App\Actions\Organization\SuspendOrganization;
use App\Actions\Organization\VerifyOrganization;
use App\Enums\OrganizationDocumentKind;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Organization\OrganizationDocumentRefused;
use App\Notifications\Organization\OrganizationStatusUpdated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

const HOSTILE_NAME = 'Piège [cliquez](https://pirate.example) <b>SA</b>';

beforeEach(function () {
    $this->organization = Organization::factory()->create(['legal_name' => HOSTILE_NAME]);
    $this->owner = User::factory()->inOrganization($this->organization)->create();
});

/** @return list<OrganizationStatusUpdated|OrganizationDocumentRefused> les cinq messages */
function organizationMessages(Organization $organization): array
{
    return [
        new OrganizationStatusUpdated($organization, VerificationStatus::Verified),
        new OrganizationStatusUpdated($organization, VerificationStatus::Rejected, 'Motif'),
        new OrganizationStatusUpdated($organization, VerificationStatus::Suspended, 'Motif'),
        new OrganizationStatusUpdated($organization, VerificationStatus::Verified, reactivated: true),
        new OrganizationDocumentRefused($organization, OrganizationDocumentKind::Rccm, 'Motif'),
    ];
}

test('chaque message nomme la structure, neutralisée dans l’e-mail', function (string $locale) {
    app()->setLocale($locale);
    $bodies = [];

    foreach (organizationMessages($this->organization) as $message) {
        $html = (string) $message->toMail($this->owner)->render();
        $bodies[] = $body = $message->toArray($this->owner)['body'];

        expect($body)->toContain(HOSTILE_NAME)
            ->and($message->toPush($this->owner)->body)->toBe($body)
            ->and($html)->toContain('Piège')->not->toContain('href="https://pirate.example')->not->toContain('<b>SA</b>')->not->toContain('notifications.');
    }

    expect(array_unique($bodies))->toHaveCount(5);
})->with(['fr', 'en']);

test('une personne membre de plusieurs structures apprend comment retrouver la bonne', function (string $locale) {
    app()->setLocale($locale);
    $member = User::factory()->inOrganization()->inOrganization($this->organization)->create();
    $switch = __('portail.organization.switch.title'); // intitulé du sélecteur

    foreach (organizationMessages($this->organization) as $message) {
        expect(implode(' ', $message->toMail($member)->outroLines))->toContain($switch)
            ->and(implode(' ', $message->toMail($this->owner)->outroLines))->not->toContain($switch);
    }
})->with(['fr', 'en']);

test('une réactivation n’est pas annoncée comme une vérification', function () {
    Notification::fake();
    $officer = User::factory()->staff(StaffRole::AccountOfficer)->create();

    app(VerifyOrganization::class)->handle($this->organization, $officer);
    app(SuspendOrganization::class)->handle($this->organization, $officer, 'Contrôle');
    app(ReactivateOrganization::class)->handle($this->organization, $officer);

    $titles = Notification::sent($this->owner, OrganizationStatusUpdated::class)->map(fn ($message) => $message->toArray($this->owner)['title'])->all();
    expect($titles)->toBe(['Votre structure est vérifiée', 'Votre structure est suspendue', 'Votre structure est réactivée']);
});

test('un refus nomme la structure dans la notification enregistrée', function () {
    app(RejectOrganization::class)->handle($this->organization, User::factory()->staff(StaffRole::AccountOfficer)->create(), 'RCCM illisible');

    $data = $this->owner->notifications()->sole()->data;
    expect($data)->toMatchArray(['status' => 'rejected', 'uuid' => $this->organization->uuid, 'reason' => 'RCCM illisible'])
        ->and($data['body'])->toContain(HOSTILE_NAME);
});

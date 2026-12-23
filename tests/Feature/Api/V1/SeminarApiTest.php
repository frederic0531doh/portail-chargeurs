<?php

use App\Enums\OrganizationRole;
use App\Enums\SeminarRegistrationStatus;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->session = SeminarSession::factory()->create([
        'title_fr' => 'Procédures d’importation', 'title_en' => 'Import procedures',
        'starts_at' => '2027-02-01 08:00:00', 'ends_at' => '2027-02-01 17:00:00', 'capacity' => 2,
    ]);
    $this->key = fn () => ['Idempotency-Key' => (string) Str::uuid()];
    $this->withHeader('Accept-Language', 'fr');
    $this->body = ['participant_name' => 'Awa Traoré', 'participant_email' => 'awa@example.ci', 'participant_phone' => '+225 07 00 00 00'];
});

test('calendrier sans jeton : sessions publiées à venir, annulées comprises ; ni brouillon ni session passée', function () {
    SeminarSession::factory()->create(['title_fr' => 'Brouillon', 'starts_at' => '2027-03-01 08:00:00', 'is_published' => false]);
    SeminarSession::factory()->create(['title_fr' => 'Passée', 'starts_at' => '2026-12-01 08:00:00', 'ends_at' => '2026-12-01 17:00:00']);
    SeminarSession::factory()->create(['title_fr' => 'Annulée', 'starts_at' => '2027-03-01 08:00:00', 'cancelled_at' => now(), 'cancellation_reason' => 'Report']);

    $this->getJson('/api/v1/seminars')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.uuid', $this->session->uuid)
        ->assertJsonPath('data.0.title', 'Procédures d’importation')
        ->assertJsonPath('data.0.kind_label', 'Séminaire')
        ->assertJsonPath('data.0.seats_left', 2)
        ->assertJsonPath('data.0.fee_xof', null)
        ->assertJsonPath('data.0.registration_open', true)
        ->assertJsonPath('data.0.cancellation_deadline', '2027-01-30T08:00:00+00:00')
        ->assertJsonPath('data.0.actions', ['can_register' => false])
        ->assertJsonPath('data.1.is_cancelled', true)->assertJsonPath('data.1.registration_open', false)
        ->assertJsonMissingPath('data.0.id');

    $this->withHeader('Accept-Language', 'en')->getJson('/api/v1/seminars?filter[kind]=seminar')->assertJsonPath('data.0.title', 'Import procedures');
    $this->getJson('/api/v1/seminars?filter[kind]=nope')->assertUnprocessable();

    // Avec un jeton, le bouton d'inscription est calculé.
    asShipper($this->owner);
    $this->getJson('/api/v1/seminars/'.$this->session->uuid)->assertOk()->assertJsonPath('data.actions.can_register', true);
    $draft = SeminarSession::factory()->create(['is_published' => false]);
    $this->getJson('/api/v1/seminars/'.$draft->uuid)->assertNotFound();
});

test('les points d’accès des inscriptions refusent un invité', function (string $method, string $path) {
    $this->json($method, '/api/v1'.$path)->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
})->with([
    ['GET', '/seminars/registrations'],
    ['POST', '/seminars/0190a6f1-0000-7000-8000-000000000000/registrations'],
    ['GET', '/seminars/registrations/0190a6f1-0000-7000-8000-000000000000'],
    ['DELETE', '/seminars/registrations/0190a6f1-0000-7000-8000-000000000000'],
    ['GET', '/seminars/registrations/0190a6f1-0000-7000-8000-000000000000/certificate'],
]);

test('inscription : clé obligatoire, réponse 201, rejouée à l’identique, doublon refusé', function () {
    asShipper($this->owner);
    $url = '/api/v1/seminars/'.$this->session->uuid.'/registrations';

    $this->postJson($url, $this->body)->assertStatus(400)->assertJsonPath('code', 'idempotency.key_required');
    $this->postJson($url, ['participant_email' => 'x'], ($this->key)())->assertUnprocessable()
        ->assertJsonValidationErrors(['participant_name', 'participant_email']);

    $key = ($this->key)();
    $first = $this->postJson($url, [...$this->body, 'status' => 'attended', 'amount_xof' => 1], $key)->assertCreated()
        ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.status_label', 'En attente')
        ->assertJsonPath('data.reference', 'FORM-2027-00001')
        ->assertJsonPath('data.session.uuid', $this->session->uuid)
        ->assertJsonPath('data.organization.uuid', $this->organization->uuid)
        ->assertJsonPath('data.participant', ['name' => 'Awa Traoré', 'email' => 'awa@example.ci', 'phone' => '+225 07 00 00 00'])
        ->assertJsonPath('data.amount_xof', null)->assertJsonPath('data.is_paid', false)->assertJsonPath('data.payment', null)
        ->assertJsonPath('data.actions', ['can_cancel' => true, 'can_pay' => false, 'can_download_certificate' => false])
        ->assertJsonMissingPath('data.id')->json();

    expect($this->postJson($url, [...$this->body, 'status' => 'attended', 'amount_xof' => 1], $key)->assertCreated()->assertHeader('Idempotency-Replayed', 'true')->json())->toBe($first)
        ->and(SeminarRegistration::query()->count())->toBe(1)
        ->and(ActivityLog::query()->where('action', 'seminar_registration.registered')->sole()->channel->value)->toBe('api');

    $this->postJson($url, $this->body, ($this->key)())->assertConflict()->assertJsonPath('code', 'seminar.already_registered');
    $this->postJson($url, [...$this->body, 'participant_email' => 'b@example.ci'], ($this->key)())->assertCreated();
    $this->postJson($url, [...$this->body, 'participant_email' => 'c@example.ci'], ($this->key)())->assertConflict()->assertJsonPath('code', 'seminar.full');
});

test('inscription : rôle agent 403, session non publiée 404, structure affichée contrôlée', function () {
    asShipper(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());
    $this->postJson('/api/v1/seminars/'.$this->session->uuid.'/registrations', $this->body, ($this->key)())->assertForbidden();

    asShipper($this->owner);
    $draft = SeminarSession::factory()->create(['is_published' => false]);
    $this->postJson('/api/v1/seminars/'.$draft->uuid.'/registrations', $this->body, ($this->key)())->assertNotFound();

    $this->withHeader('X-Organization', Organization::factory()->create()->uuid)
        ->postJson('/api/v1/seminars/'.$this->session->uuid.'/registrations', $this->body, ($this->key)())
        ->assertConflict()->assertJsonPath('code', 'organization.not_active');
});

test('liste, détail et annulation ; une autre structure reçoit 404', function () {
    asShipper($this->owner);
    $uuid = $this->postJson('/api/v1/seminars/'.$this->session->uuid.'/registrations', $this->body, ($this->key)())->json('data.uuid');

    $other = Organization::factory()->verified()->create();
    $foreign = SeminarRegistration::factory()->for($this->session, 'session')->for($other)->create(['participant_email' => 'z@example.ci']);

    $this->getJson('/api/v1/seminars/registrations')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson('/api/v1/seminars/registrations?filter[status]=confirmed')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/seminars/registrations?filter[session]='.$this->session->uuid)->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/seminars/registrations/'.$uuid)->assertOk()->assertJsonPath('data.uuid', $uuid);

    $this->getJson('/api/v1/seminars/registrations/'.$foreign->uuid)->assertNotFound();
    $this->deleteJson('/api/v1/seminars/registrations/'.$foreign->uuid)->assertNotFound();
    $this->getJson('/api/v1/seminars/registrations/'.$foreign->uuid.'/certificate')->assertNotFound();

    $this->deleteJson('/api/v1/seminars/registrations/'.$uuid)->assertOk()
        ->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.actions.can_cancel', false);
    $this->deleteJson('/api/v1/seminars/registrations/'.$uuid)->assertConflict()->assertJsonPath('code', 'seminar_registration.invalid_transition');

    $late = SeminarRegistration::factory()->for(SeminarSession::factory()->create(['starts_at' => '2027-01-11 08:00:00']), 'session')->for($this->organization)->create();
    $this->deleteJson('/api/v1/seminars/registrations/'.$late->uuid)->assertConflict()->assertJsonPath('code', 'seminar.cancellation_closed');
});

test('séminaire payant : paiement par POST /payments', function () {
    $this->session->forceFill(['fee_xof' => 25000])->save();
    asShipper($this->owner);
    $this->getJson('/api/v1/seminars/'.$this->session->uuid)->assertJsonPath('data.fee_xof', 25000);
    $uuid = $this->postJson('/api/v1/seminars/'.$this->session->uuid.'/registrations', $this->body, ($this->key)())->assertCreated()
        ->assertJsonPath('data.amount_xof', 25000)->assertJsonPath('data.actions.can_pay', true)->json('data.uuid');

    $this->postJson('/api/v1/payments', ['payable_type' => 'seminar_registration', 'payable_uuid' => $uuid], ($this->key)())->assertCreated()
        ->assertJsonPath('payment.payable_type', 'seminar_registration')->assertJsonPath('payment.amount_xof', 25000)
        ->assertJsonPath('payment.payable_reference', 'FORM-2027-00001');
    $this->getJson('/api/v1/seminars/registrations/'.$uuid)->assertJsonPath('data.payment.status', 'pending');
});

test('attestation : réservée aux présents, adresse signée à appeler avec le jeton', function () {
    asShipper($this->owner);
    $registration = SeminarRegistration::factory()->for($this->session, 'session')->for($this->organization)->create();
    $registration->forceFill(['status' => SeminarRegistrationStatus::Confirmed, 'reference' => 'FORM-2027-00009'])->save();

    $this->getJson("/api/v1/seminars/registrations/{$registration->uuid}/certificate")->assertConflict()->assertJsonPath('code', 'seminar.no_certificate');

    $registration->forceFill(['status' => SeminarRegistrationStatus::Attended])->save();
    $this->getJson("/api/v1/seminars/registrations/{$registration->uuid}/certificate")->assertConflict()
        ->assertJsonPath('code', 'seminar.certificate_pending')->assertJsonPath('retry_after', 30);

    Storage::disk('private')->put('seminars/test.pdf', PDF_BYTES);
    $registration->forceFill(['certificate_path' => 'seminars/test.pdf'])->save();
    $url = $this->getJson("/api/v1/seminars/registrations/{$registration->uuid}")->assertJsonPath('data.certificate_ready', true)
        ->assertJsonPath('data.actions.can_download_certificate', true)->json('data.uuid');
    $link = $this->getJson("/api/v1/seminars/registrations/{$url}/certificate")->assertOk()->json('data.download_url');

    $this->get($link)->assertOk()->assertHeader('Content-Disposition', 'attachment; filename=attestation-form-2027-00009.pdf');
    $this->get(str_replace('signature=', 'signature=x', $link))->assertForbidden();
});

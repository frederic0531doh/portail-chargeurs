<?php

use App\Enums\SeminarRegistrationStatus;
use App\Enums\StaffRole;
use App\Events\SeminarRegistrationChanged;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use App\Models\User;
use App\Notifications\Seminar\SeminarRegistrationUpdated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    Notification::fake();
    Queue::fake();
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Ivoire Négoce']);
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->officer = confirmedAgent(StaffRole::TrainingOfficer);
});

function adminSeminarLogged(string $action, SeminarSession $session, User $by): bool
{
    return ActivityLog::query()->where('action', $action)->where('user_id', $by->id)->whereMorphedTo('subject', $session)->exists();
}

function adminSeminarRegistration(SeminarSession $session, Organization $organization, User $by, array $data = []): SeminarRegistration
{
    static $number = 0;
    $number++;

    return SeminarRegistration::factory()->for($session, 'session')->for($organization)->create([
        'user_id' => $by->id,
        'reference' => sprintf('FORM-2027-%05d', $number),
        ...$data,
    ]);
}

/** @return array<string, mixed> */
function adminSeminarForm(array $overrides = []): array
{
    return [...[
        'kind' => 'seminar', 'title_fr' => 'Session saisie', 'title_en' => '', 'description_fr' => '', 'description_en' => '',
        'city' => 'Abidjan', 'venue' => '', 'starts_at' => '2027-02-15T09:00', 'ends_at' => '2027-02-15T17:00', 'capacity' => '', 'fee_xof' => '',
    ], ...$overrides];
}

test('la liste sépare sessions à venir, brouillons, passées et annulées, avec places et inscriptions en attente', function () {
    $upcoming = SeminarSession::factory()->create(['title_fr' => 'Session à venir', 'capacity' => 20]);
    adminSeminarRegistration($upcoming, $this->organization, $this->owner);
    adminSeminarRegistration($upcoming, $this->organization, $this->owner, ['status' => SeminarRegistrationStatus::Confirmed]);
    SeminarSession::factory()->create(['title_fr' => 'Session brouillon', 'is_published' => false, 'capacity' => null]);
    SeminarSession::factory()->create(['title_fr' => 'Session passée', 'starts_at' => now()->subDays(10), 'ends_at' => now()->subDays(9)]);
    SeminarSession::factory()->create(['title_fr' => 'Session annulée', 'cancelled_at' => now(), 'cancellation_reason' => 'Report']);
    $this->actingAs($this->officer);

    $this->get(route('admin.seminars.index'))->assertOk()
        ->assertSee('Session à venir')->assertSee('2 / 20')->assertSeeHtml('<span class="badge badge-warning tabular-nums">1</span>')
        ->assertDontSee('Session brouillon')->assertDontSee('Session passée')
        ->assertSee('[à fournir]');
    $this->get(route('admin.seminars.index', ['statut' => 'brouillons']))->assertSee('Session brouillon')->assertSee('places non comptées');
    $this->get(route('admin.seminars.index', ['statut' => 'passees']))->assertSee('Session passée')->assertDontSee('Session à venir');
    $this->get(route('admin.seminars.index', ['statut' => 'annulees']))->assertSee('Session annulée');
    $this->get(route('admin.seminars.index', ['statut' => 'a-confirmer']))->assertSee('Session à venir')->assertDontSee('Session brouillon');
    $this->get('/admin')->assertSeeHtml('data-queue="seminars">1<');
});

test('l’agent crée une session non publiée, la modifie, puis la publie et la retire', function () {
    $this->actingAs($this->officer);

    $this->post(route('admin.seminars.store'), adminSeminarForm(['capacity' => '1 000', 'fee_xof' => '25 000']))->assertSessionHas('success');

    $session = SeminarSession::query()->sole();
    expect($session)->is_published->toBeFalse()->capacity->toBe(1000)->fee_xof->toBe(25000)->title_en->toBeNull()
        ->and($session->starts_at->utc()->format('Y-m-d H:i'))->toBe('2027-02-15 09:00')
        ->and(adminSeminarLogged('seminar_session.created', $session, $this->officer))->toBeTrue();

    $this->put(route('admin.seminars.update', $session), adminSeminarForm(['title_fr' => 'Titre corrigé', 'fee_xof' => '']))
        ->assertRedirect(route('admin.seminars.show', $session))->assertSessionHas('success', 'Session enregistrée.');
    expect($session->fresh())->title_fr->toBe('Titre corrigé')->fee_xof->toBeNull()
        ->and(adminSeminarLogged('seminar_session.updated', $session, $this->officer))->toBeTrue();

    $this->post(route('admin.seminars.publish', $session))->assertSessionHas('success');
    expect($session->fresh()->is_published)->toBeTrue()->and(adminSeminarLogged('seminar_session.published', $session, $this->officer))->toBeTrue();

    $this->post(route('admin.seminars.unpublish', $session))->assertSessionHas('success');
    expect($session->fresh()->is_published)->toBeFalse()->and(adminSeminarLogged('seminar_session.unpublished', $session, $this->officer))->toBeTrue();
});

test('le formulaire signale les champs manquants, une fin avant le début et une capacité sous les inscrits', function () {
    $this->actingAs($this->officer)->from(route('admin.seminars.create'))
        ->post(route('admin.seminars.store'), adminSeminarForm(['title_fr' => ' ', 'city' => '', 'kind' => 'autre']))
        ->assertRedirect(route('admin.seminars.create'))->assertSessionHasErrors(['title_fr', 'city', 'kind']);

    $this->post(route('admin.seminars.store'), adminSeminarForm(['ends_at' => '2027-02-15T08:00']))
        ->assertSessionHasErrors(['ends_at' => __('domain.seminar_ends_before_start')]);

    $session = SeminarSession::factory()->create(['capacity' => 10]);
    adminSeminarRegistration($session, $this->organization, $this->owner);
    adminSeminarRegistration($session, $this->organization, $this->owner);
    $this->put(route('admin.seminars.update', $session), adminSeminarForm(['capacity' => '1']))
        ->assertSessionHasErrors(['capacity' => __('domain.seminar_capacity_below', ['count' => 2])]);

    expect(SeminarSession::query()->count())->toBe(1)->and($session->fresh()->capacity)->toBe(10);
});

test('publier une session déjà commencée est refusé en message', function () {
    $session = SeminarSession::factory()->create(['is_published' => false, 'starts_at' => now()->subHour()]);

    $this->actingAs($this->officer)->post(route('admin.seminars.publish', $session))
        ->assertRedirect(route('admin.seminars.show', $session))->assertSessionHas('error', __('domain.seminar_session_past'));
    expect($session->fresh()->is_published)->toBeFalse();
});

test('l’annulation exige un motif, annule les inscriptions en cours et prévient les inscrits', function () {
    $session = SeminarSession::factory()->create();
    $pending = adminSeminarRegistration($session, $this->organization, $this->owner);
    $confirmed = adminSeminarRegistration($session, $this->organization, $this->owner, ['status' => SeminarRegistrationStatus::Confirmed]);
    $this->actingAs($this->officer);

    $this->get(route('admin.seminars.show', $session))->assertOk()
        ->assertSee('Les 2 inscriptions en cours (en attente ou confirmées) seront annulées et leurs inscrits prévenus, avec le motif.');

    $this->from(route('admin.seminars.show', $session))->post(route('admin.seminars.cancel', $session), ['reason' => ' '])
        ->assertSessionHasErrors(['reason' => 'Saisissez le motif : les inscrits le liront.']);
    expect($session->fresh()->isCancelled())->toBeFalse();

    $this->post(route('admin.seminars.cancel', $session), ['reason' => 'Salle indisponible'])
        ->assertSessionHas('success', 'Session annulée. 2 inscriptions annulées ; leurs inscrits sont prévenus, avec le motif.');

    expect($session->fresh())->cancellation_reason->toBe('Salle indisponible')
        ->and($pending->fresh()->status)->toBe(SeminarRegistrationStatus::Cancelled)
        ->and($confirmed->fresh()->status)->toBe(SeminarRegistrationStatus::Cancelled)
        ->and(adminSeminarLogged('seminar_session.cancelled', $session, $this->officer))->toBeTrue();
    Notification::assertSentTo($this->owner, SeminarRegistrationUpdated::class, fn ($notification) => $notification->change === SeminarRegistrationChanged::SESSION_CANCELLED);

    $this->get(route('admin.seminars.show', $session))->assertSee('Motif communiqué aux inscrits : Salle indisponible')->assertDontSee('Annuler la session');
});

test('l’agent confirme ou refuse une inscription, et la structure en est prévenue', function () {
    $session = SeminarSession::factory()->create();
    $first = adminSeminarRegistration($session, $this->organization, $this->owner);
    $second = adminSeminarRegistration($session, $this->organization, $this->owner);
    $this->actingAs($this->officer);

    $this->get(route('admin.seminars.show', $session))->assertOk()
        ->assertSee($first->reference)->assertSee('Ivoire Négoce')->assertSee($first->participant_name)->assertSee('Sans paiement en ligne')
        ->assertDontSeeHtml('href="'.route('admin.organizations.show', $this->organization).'"');
    $this->actingAs(confirmedAgent(StaffRole::SuperAdmin))->get(route('admin.seminars.show', $session))
        ->assertSeeHtml('href="'.route('admin.organizations.show', $this->organization).'"');
    $this->actingAs($this->officer);

    $this->post(route('admin.seminars.registrations.confirm', [$session, $first]))->assertSessionHas('success');
    expect($first->fresh())->status->toBe(SeminarRegistrationStatus::Confirmed)->confirmed_at->not->toBeNull()
        ->and($first->statusHistories()->where('to', 'confirmed')->where('user_id', $this->officer->id)->exists())->toBeTrue();
    Notification::assertSentTo($this->owner, SeminarRegistrationUpdated::class, fn ($notification) => $notification->change === SeminarRegistrationChanged::CONFIRMED);

    $this->post(route('admin.seminars.registrations.refuse', [$session, $second]), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post(route('admin.seminars.registrations.refuse', [$session, $second]), ['reason' => 'Profil hors public visé'])->assertSessionHas('success');
    expect($second->fresh())->status->toBe(SeminarRegistrationStatus::Cancelled)->cancellation_reason->toBe('Profil hors public visé');
    Notification::assertSentTo($this->owner, SeminarRegistrationUpdated::class, fn ($notification) => $notification->change === SeminarRegistrationChanged::REFUSED);
});

test('une inscription payante non payée ne se confirme pas : refus en message', function () {
    $session = SeminarSession::factory()->create(['fee_xof' => 15000]);
    $registration = adminSeminarRegistration($session, $this->organization, $this->owner, ['amount_xof' => 15000]);
    $this->actingAs($this->officer);

    $this->get(route('admin.seminars.show', $session))->assertSee('À payer')->assertSee('Confirmée par son paiement');
    $this->from(route('admin.seminars.show', $session))->post(route('admin.seminars.registrations.confirm', [$session, $registration]))
        ->assertRedirect(route('admin.seminars.show', $session))->assertSessionHas('error', __('domain.seminar_payment_required'));
    expect($registration->fresh()->status)->toBe(SeminarRegistrationStatus::Pending);
});

test('une inscription d’une autre session répond 404', function () {
    $session = SeminarSession::factory()->create();
    $other = adminSeminarRegistration(SeminarSession::factory()->create(), $this->organization, $this->owner);

    $this->actingAs($this->officer)->post(route('admin.seminars.registrations.confirm', [$session, $other]))->assertNotFound();
});

test('la présence se saisit en groupe une fois la session commencée', function () {
    $session = SeminarSession::factory()->create(['starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(8)]);
    $first = adminSeminarRegistration($session, $this->organization, $this->owner, ['status' => SeminarRegistrationStatus::Confirmed]);
    $second = adminSeminarRegistration($session, $this->organization, $this->owner, ['status' => SeminarRegistrationStatus::Confirmed]);
    $pending = adminSeminarRegistration($session, $this->organization, $this->owner);
    $this->actingAs($this->officer);

    $this->post(route('admin.seminars.attendance', $session), ['registrations' => [$first->uuid]])
        ->assertSessionHas('error', __('domain.seminar_session_not_started'));
    $this->get(route('admin.seminars.show', $session))->assertSee('La présence se saisit une fois la session commencée.')->assertDontSee('Marquer présents');

    $this->travel(1)->days();
    $this->travel(1)->hours();

    $this->get(route('admin.seminars.show', $session))->assertOk()->assertSee('Marquer présents')
        ->assertSeeHtml('value="'.$first->uuid.'" form="inscriptions-bulk"')->assertDontSeeHtml('value="'.$pending->uuid.'" form="inscriptions-bulk"');

    $this->post(route('admin.seminars.attendance', $session), [])->assertSessionHasErrors(['registrations' => 'Cochez au moins un participant présent.']);
    $this->post(route('admin.seminars.attendance', $session), ['registrations' => [$first->uuid, $pending->uuid]])->assertSessionHas('error');
    expect($first->fresh()->status)->toBe(SeminarRegistrationStatus::Confirmed);

    $this->post(route('admin.seminars.attendance', $session), ['registrations' => [$first->uuid, $second->uuid]])
        ->assertSessionHas('success', '2 participants marqués présents. Leurs attestations sont en préparation.');
    expect($first->fresh()->status)->toBe(SeminarRegistrationStatus::Attended)
        ->and($second->fresh()->attended_at)->not->toBeNull()
        ->and(adminSeminarLogged('seminar_session.attendance_recorded', $session, $this->officer))->toBeTrue();
});

test('l’agent régénère et télécharge l’attestation d’un participant présent', function () {
    $session = SeminarSession::factory()->create(['starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);
    $attended = adminSeminarRegistration($session, $this->organization, $this->owner, [
        'status' => SeminarRegistrationStatus::Attended, 'certificate_path' => 'seminars/s/attestation.pdf',
    ]);
    $confirmed = adminSeminarRegistration($session, $this->organization, $this->owner, ['status' => SeminarRegistrationStatus::Confirmed]);
    $this->actingAs($this->officer);

    $this->get(route('admin.seminars.registrations.certificate', [$session, $attended]))->assertSessionHas('error', __('domain.seminar_certificate_pending'));
    $this->get(route('admin.seminars.registrations.certificate', [$session, $confirmed]))->assertSessionHas('error', __('domain.seminar_no_certificate'));

    Storage::disk('private')->put('seminars/s/attestation.pdf', '%PDF-1.4');
    $this->get(route('admin.seminars.registrations.certificate', [$session, $attended]))->assertOk()->assertDownload('attestation-'.strtolower($attended->reference).'.pdf');

    $this->post(route('admin.seminars.registrations.certificate.regenerate', [$session, $attended]))->assertSessionHas('success');
    expect(ActivityLog::query()->where('action', 'seminar_registration.certificate_regenerated')->where('user_id', $this->officer->id)->exists())->toBeTrue();
    $this->post(route('admin.seminars.registrations.certificate.regenerate', [$session, $confirmed]))->assertSessionHas('error', __('domain.seminar_no_certificate'));
});

test('l’export CSV donne l’en-tête et une ligne par inscription', function () {
    $session = SeminarSession::factory()->create(['title_fr' => 'Douane et fret']);
    $registration = adminSeminarRegistration($session, $this->organization, $this->owner, ['participant_name' => 'Awa Koné']);

    $response = $this->actingAs($this->officer)->get(route('admin.seminars.export', $session))->assertOk();
    $content = $response->streamedContent();

    expect($content)->toStartWith("\xEF\xBB\xBFRéférence;Structure;Participant")
        ->toContain($registration->reference.';"Ivoire Négoce";"Awa Koné"')
        ->and(adminSeminarLogged('seminar_session.exported', $session, $this->officer))->toBeTrue();
});

test('un éditeur ou un agent BSC reçoit 403 sur chaque route, un invité va à la connexion', function () {
    $session = SeminarSession::factory()->create();
    $registration = adminSeminarRegistration($session, $this->organization, $this->owner);
    $routes = [
        ['get', route('admin.seminars.index')],
        ['get', route('admin.seminars.create')],
        ['post', route('admin.seminars.store')],
        ['get', route('admin.seminars.show', $session)],
        ['get', route('admin.seminars.edit', $session)],
        ['put', route('admin.seminars.update', $session)],
        ['post', route('admin.seminars.publish', $session)],
        ['post', route('admin.seminars.unpublish', $session)],
        ['post', route('admin.seminars.cancel', $session)],
        ['post', route('admin.seminars.attendance', $session)],
        ['get', route('admin.seminars.export', $session)],
        ['post', route('admin.seminars.registrations.confirm', [$session, $registration])],
        ['post', route('admin.seminars.registrations.refuse', [$session, $registration])],
        ['post', route('admin.seminars.registrations.certificate.regenerate', [$session, $registration])],
        ['get', route('admin.seminars.registrations.certificate', [$session, $registration])],
    ];
    $data = [...adminSeminarForm(), 'reason' => 'Pirate', 'registrations' => [$registration->uuid]];

    foreach ($routes as [$method, $url]) {
        $this->{$method}($url, $data)->assertRedirect(route('admin.login'));
    }

    foreach ([StaffRole::Editor, StaffRole::BscOfficer] as $role) {
        $this->actingAs(confirmedAgent($role));

        foreach ($routes as [$method, $url]) {
            expect($this->{$method}($url, $data)->status())->toBe(403, $role->value.' '.$method.' '.$url);
        }
    }

    expect($registration->fresh()->status)->toBe(SeminarRegistrationStatus::Pending)->and($session->fresh()->isCancelled())->toBeFalse();
});

test('le super administrateur ouvre le module', function () {
    $session = SeminarSession::factory()->create(['is_published' => false]);

    $this->actingAs(confirmedAgent(StaffRole::SuperAdmin))->get(route('admin.seminars.show', $session))->assertOk()->assertSee('Publier la session');
});

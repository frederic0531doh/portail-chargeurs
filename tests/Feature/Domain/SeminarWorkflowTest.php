<?php

use App\Actions\Payment\RecordPaymentEvent;
use App\Actions\Payment\StartPayment;
use App\Actions\Seminar\CancelSeminarRegistration;
use App\Actions\Seminar\CancelSeminarSession;
use App\Actions\Seminar\ConfirmSeminarRegistration;
use App\Actions\Seminar\CreateSeminarSession;
use App\Actions\Seminar\ExportSeminarRegistrations;
use App\Actions\Seminar\PublishSeminarSession;
use App\Actions\Seminar\RecordSeminarAttendance;
use App\Actions\Seminar\RefuseSeminarRegistration;
use App\Actions\Seminar\RegenerateSeminarCertificate;
use App\Actions\Seminar\RegisterSeminarParticipant;
use App\Actions\Seminar\RemindSeminarParticipants;
use App\Actions\Seminar\UnpublishSeminarSession;
use App\Actions\Seminar\UpdateSeminarSession;
use App\Enums\OrganizationRole;
use App\Enums\PaymentStatus;
use App\Enums\SeminarKind;
use App\Enums\SeminarRegistrationStatus;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use App\Models\User;
use App\Notifications\Seminar\SeminarParticipantMessage;
use App\Notifications\Seminar\SeminarRegistrationUpdated;
use App\Services\Payment\PaymentEvent;
use App\Support\Seminar\RegistrationExport;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->manager = User::factory()->inOrganization($this->organization, OrganizationRole::Manager)->create();
    $this->member = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    $this->officer = User::factory()->staff(StaffRole::TrainingOfficer)->create();
    $this->session = SeminarSession::factory()->create(['starts_at' => '2027-02-01 08:00:00', 'ends_at' => '2027-02-01 17:00:00', 'capacity' => 2]);
    $this->participant = fn (array $data = []) => ['participant_name' => 'Awa Traoré', 'participant_email' => 'awa@example.ci', 'participant_phone' => '+225 07 00 00 00', ...$data];
    $this->register = fn (array $data = [], ?SeminarSession $session = null, ?User $user = null, ?Organization $organization = null) => app(RegisterSeminarParticipant::class)
        ->handle($session ?? $this->session, $organization ?? $this->organization, $user ?? $this->owner, ($this->participant)($data));
    $this->refusal = function (Closure $run): string {
        try {
            $run();
        } catch (ActionRefused|InvalidTransition $e) {
            return $e->errorCode;
        }

        return 'aucune erreur';
    };
});

/** Inscription au statut voulu, sans passer par les actions. */
function registrationAt(SeminarRegistrationStatus $status, SeminarSession $session, Organization $organization, array $data = []): SeminarRegistration
{
    $registration = SeminarRegistration::factory()->for($session, 'session')->for($organization)->create();
    $registration->forceFill(['status' => $status, 'reference' => 'FORM-2027-'.Str::padLeft((string) $registration->id, 5, '0'), ...$data])->save();

    return $registration->fresh();
}

// --- Sessions ---

test('sessions : créées non publiées par un agent de la formation, contrôlées, puis publiées et retirées', function () {
    $data = ['kind' => 'workshop', 'title_fr' => 'Atelier', 'city' => 'San Pedro', 'starts_at' => '2027-03-01T08:00', 'ends_at' => '2027-03-01T07:00', 'capacity' => 30];

    expect(fn () => app(CreateSeminarSession::class)->handle($this->owner, $data))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CreateSeminarSession::class)->handle(User::factory()->staff(StaffRole::Editor)->create(), $data))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CreateSeminarSession::class)->handle($this->officer, $data))->toThrow(ValidationException::class)
        ->and(fn () => app(CreateSeminarSession::class)->handle($this->officer, [...$data, 'starts_at' => null, 'ends_at' => null]))->toThrow(ValidationException::class);

    $inactive = User::factory()->staff(StaffRole::TrainingOfficer)->create(['is_active' => false]);
    expect(fn () => app(CreateSeminarSession::class)->handle($inactive, [...$data, 'ends_at' => null]))->toThrow(AuthorizationException::class);

    $session = app(CreateSeminarSession::class)->handle(User::factory()->staff(StaffRole::SuperAdmin)->create(), [...$data, 'ends_at' => '2027-03-01T17:00', 'is_published' => true]);
    expect($session)->is_published->toBeFalse()->kind->toBe(SeminarKind::Workshop)->fee_xof->toBeNull()
        ->and($session->starts_at->toIso8601String())->toBe('2027-03-01T08:00:00+00:00')
        ->and(ActivityLog::query()->where('action', 'seminar_session.created')->sole()->changes)->toBe(['kind' => 'workshop']);

    expect(app(PublishSeminarSession::class)->handle($session, $this->officer))->toBeTrue()
        ->and(app(PublishSeminarSession::class)->handle($session, $this->officer))->toBeFalse()
        ->and(app(UnpublishSeminarSession::class)->handle($session, $this->officer))->toBeTrue()
        ->and($session->fresh()->is_published)->toBeFalse();

    expect(app(UpdateSeminarSession::class)->handle($session, $this->officer, ['venue' => 'Salle A', 'title_fr' => 'Atelier']))->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'seminar_session.updated')->sole()->changes)->toBe(['fields' => ['venue']]);

    $this->travelTo('2027-03-01 09:00:00');
    expect(($this->refusal)(fn () => app(PublishSeminarSession::class)->handle($session, $this->officer)))->toBe('seminar.session_past');
});

test('la capacité ne descend pas sous le nombre d’inscrits', function () {
    ($this->register)();
    ($this->register)(['participant_email' => 'autre@example.ci']);

    expect(fn () => app(UpdateSeminarSession::class)->handle($this->session, $this->officer, ['capacity' => 1]))->toThrow(ValidationException::class)
        ->and(app(UpdateSeminarSession::class)->handle($this->session, $this->officer, ['capacity' => 3]))->toBeTrue();
});

test('annulation d’une session : inscriptions annulées avec le motif, inscrits prévenus, plus de modification', function () {
    $pending = ($this->register)();
    $confirmed = registrationAt(SeminarRegistrationStatus::Confirmed, $this->session, $this->organization, ['user_id' => $this->manager->id]);

    expect(fn () => app(CancelSeminarSession::class)->handle($this->session, $this->officer, ' '))->toThrow(ValidationException::class);
    expect(app(CancelSeminarSession::class)->handle($this->session, $this->officer, 'Formateur indisponible'))->toBe(2);

    expect($pending->fresh())->status->toBe(SeminarRegistrationStatus::Cancelled)->cancellation_reason->toBe('Formateur indisponible')
        ->and($confirmed->fresh()->statusHistories()->first()->comment)->toBe('Formateur indisponible')
        ->and($this->session->fresh()->isCancelled())->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'seminar_session.cancelled')->sole()->changes)->toBe(['registrations' => 2]);
    Notification::assertSentTo($this->owner, SeminarRegistrationUpdated::class, fn ($n) => $n->change === 'session_cancelled' && $n->reason === 'Formateur indisponible');
    Notification::assertSentTo($this->manager, SeminarRegistrationUpdated::class, fn ($n) => $n->change === 'session_cancelled');

    expect(($this->refusal)(fn () => app(UpdateSeminarSession::class)->handle($this->session, $this->officer, ['venue' => 'X'])))->toBe('seminar.session_cancelled')
        ->and(($this->refusal)(fn () => ($this->register)(['participant_email' => 'neuf@example.ci'])))->toBe('seminar.registration_closed');

    app(UnpublishSeminarSession::class)->handle($this->session, $this->officer);
    expect(($this->refusal)(fn () => app(PublishSeminarSession::class)->handle($this->session, $this->officer)))->toBe('seminar.session_cancelled');
});

test('une session commencée ne s’annule plus', function () {
    $this->travelTo('2027-02-01 08:30:00');

    expect(($this->refusal)(fn () => app(CancelSeminarSession::class)->handle($this->session, $this->officer, 'Trop tard')))->toBe('seminar.session_started');
});

// --- Inscriptions ---

test('inscription par le titulaire ou le gestionnaire d’une structure vérifiée, sans tarif : rien à payer', function () {
    $registration = ($this->register)(['participant_email' => ' Awa@Example.CI ', 'participant_name' => '  Awa   Traoré ']);

    expect($registration)->status->toBe(SeminarRegistrationStatus::Pending)->participant_email->toBe('awa@example.ci')
        ->participant_name->toBe('Awa Traoré')->user_id->toBe($this->owner->id)->amount_xof->toBeNull()
        ->reference->toBe('FORM-2027-00001')
        ->and($registration->amountDue())->toBeNull();

    $log = ActivityLog::query()->where('action', 'seminar_registration.registered')->sole();
    expect($log->changes)->toBe(['session' => $this->session->uuid, 'amount_xof' => null])
        ->and(json_encode($log->changes))->not->toContain('awa');
    Notification::assertSentTo($this->owner, SeminarRegistrationUpdated::class, fn ($n) => $n->change === 'registered');
    Notification::assertSentTo(new AnonymousNotifiable, SeminarParticipantMessage::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'awa@example.ci');

    ($this->register)(['participant_email' => 'b@example.ci'], user: $this->manager);
    expect(fn () => ($this->register)(['participant_email' => 'c@example.ci'], user: $this->member))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->register)(['participant_email' => 'c@example.ci'], user: $this->officer))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->register)(['participant_email' => 'c@example.ci'], organization: Organization::factory()->verified()->create()))->toThrow(AuthorizationException::class);

    $pending = Organization::factory()->create();
    expect(fn () => ($this->register)(['participant_email' => 'c@example.ci'], user: User::factory()->inOrganization($pending)->create(), organization: $pending))
        ->toThrow(AuthorizationException::class);
});

test('saisie du participant contrôlée', function (array $data) {
    expect(fn () => ($this->register)($data))->toThrow(ValidationException::class);
})->with([
    'nom absent' => [['participant_name' => '']],
    'e-mail invalide' => [['participant_email' => 'pas-un-email']],
    'téléphone invalide' => [['participant_phone' => 'appelez-moi']],
]);

test('places limitées : la session complète refuse, même depuis une session lue avant la dernière inscription', function () {
    $stale = SeminarSession::query()->find($this->session->id); // lue par un second envoi simultané
    ($this->register)(['participant_email' => 'a@example.ci']);
    ($this->register)(['participant_email' => 'b@example.ci']);

    expect(($this->refusal)(fn () => ($this->register)(['participant_email' => 'c@example.ci'], session: $stale)))->toBe('seminar.full')
        ->and($this->session->activeRegistrations()->count())->toBe(2)
        ->and($this->session->fresh()->seatsLeft())->toBe(0);

    // Une annulation libère la place.
    app(CancelSeminarRegistration::class)->handle(SeminarRegistration::query()->first(), $this->owner);
    expect(($this->refusal)(fn () => ($this->register)(['participant_email' => 'c@example.ci'])))->toBe('aucune erreur');

    // Capacité vide : places non comptées.
    $open = SeminarSession::factory()->create(['starts_at' => '2027-02-01 08:00:00', 'capacity' => null]);
    foreach (range(1, 3) as $i) {
        ($this->register)(['participant_email' => "p{$i}@example.ci"], session: $open);
    }
    expect($open->fresh()->seatsLeft())->toBeNull();
});

test('doublon : même e-mail sur la même session refusé, toutes structures confondues ; permis après une annulation', function () {
    $first = ($this->register)();
    $other = Organization::factory()->verified()->create();
    $otherOwner = User::factory()->inOrganization($other)->create();

    expect(($this->refusal)(fn () => ($this->register)(['participant_email' => 'AWA@example.ci'])))->toBe('seminar.already_registered')
        ->and(($this->refusal)(fn () => ($this->register)(user: $otherOwner, organization: $other)))->toBe('seminar.already_registered');

    $elsewhere = SeminarSession::factory()->create(['starts_at' => '2027-02-02 08:00:00']);
    expect(($this->refusal)(fn () => ($this->register)(session: $elsewhere)))->toBe('aucune erreur');

    app(CancelSeminarRegistration::class)->handle($first, $this->owner);
    expect(($this->refusal)(fn () => ($this->register)()))->toBe('aucune erreur');
});

test('inscriptions fermées : session retirée, sans date ou commencée', function () {
    app(UnpublishSeminarSession::class)->handle($this->session, $this->officer);
    expect(($this->refusal)(fn () => ($this->register)()))->toBe('seminar.registration_closed');

    $undated = SeminarSession::factory()->create(['starts_at' => null]);
    expect(($this->refusal)(fn () => ($this->register)(session: $undated)))->toBe('seminar.registration_closed');

    $started = SeminarSession::factory()->create(['starts_at' => '2027-01-10 08:00:00']);
    expect(($this->refusal)(fn () => ($this->register)(session: $started)))->toBe('seminar.registration_closed');
});

test('confirmation et refus par l’OIC ; un agent d’un autre module est refusé', function () {
    $registration = ($this->register)();

    expect(fn () => app(ConfirmSeminarRegistration::class)->handle($registration, User::factory()->staff(StaffRole::Editor)->create()))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ConfirmSeminarRegistration::class)->handle($registration, $this->owner))->toThrow(AuthorizationException::class);

    app(ConfirmSeminarRegistration::class)->handle($registration, $this->officer);
    expect($registration->fresh())->status->toBe(SeminarRegistrationStatus::Confirmed)->confirmed_at->not->toBeNull()
        ->and($registration->statusHistories()->first()->only(['from', 'to']))->toBe(['from' => 'pending', 'to' => 'confirmed']);
    Notification::assertSentTo($this->owner, SeminarRegistrationUpdated::class, fn ($n) => $n->change === 'confirmed');
    expect(($this->refusal)(fn () => app(ConfirmSeminarRegistration::class)->handle($registration, $this->officer)))->toBe('seminar_registration.invalid_transition');

    expect(fn () => app(RefuseSeminarRegistration::class)->handle($registration, $this->officer, ''))->toThrow(ValidationException::class);
    app(RefuseSeminarRegistration::class)->handle($registration, $this->officer, 'Profil non concerné');
    expect($registration->fresh())->status->toBe(SeminarRegistrationStatus::Cancelled)->cancellation_reason->toBe('Profil non concerné')
        ->and(ActivityLog::query()->where('action', 'seminar_registration.cancelled')->sole()->changes)->toBe(['from' => 'confirmed', 'to' => 'cancelled']);
    Notification::assertSentTo($this->owner, SeminarRegistrationUpdated::class, fn ($n) => $n->change === 'refused' && $n->reason === 'Profil non concerné');
});

test('séminaire payant : paiement en ligne, qui confirme l’inscription ; l’agent ne confirme pas sans paiement', function () {
    $this->session->forceFill(['fee_xof' => 25000])->save();
    $registration = ($this->register)();
    expect($registration->amount_xof)->toBe(25000)->and($registration->amountDue())->toBe(25000);

    // Un tarif changé ensuite ne modifie pas l'inscription.
    $this->session->forceFill(['fee_xof' => 30000])->save();
    expect($registration->fresh()->amountDue())->toBe(25000);

    expect(($this->refusal)(fn () => app(ConfirmSeminarRegistration::class)->handle($registration, $this->officer)))->toBe('seminar.payment_required')
        ->and(fn () => app(StartPayment::class)->handle($registration, $this->member, (string) Str::uuid()))->toThrow(AuthorizationException::class);

    $payment = app(StartPayment::class)->handle($registration, $this->owner, (string) Str::uuid());
    expect($payment->amount_xof)->toBe(25000);
    app(RecordPaymentEvent::class)->handle('fake', new PaymentEvent($payment->provider_reference, PaymentStatus::Paid, 25000));

    expect($registration->fresh())->status->toBe(SeminarRegistrationStatus::Confirmed)
        ->and($registration->fresh()->amountDue())->toBeNull()
        ->and($registration->fresh()->hasConfirmedPayment())->toBeTrue();
    Notification::assertSentTo($this->owner, SeminarRegistrationUpdated::class, fn ($n) => $n->change === 'confirmed');

    // Payée : le chargeur n'annule plus en ligne.
    expect(($this->refusal)(fn () => app(CancelSeminarRegistration::class)->handle($registration->fresh(), $this->owner)))->toBe('payment.already_paid');
});

test('annulation par le chargeur jusqu’à 48 heures avant le début, par le titulaire ou le gestionnaire', function () {
    $registration = ($this->register)();

    expect(fn () => app(CancelSeminarRegistration::class)->handle($registration, $this->member))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CancelSeminarRegistration::class)->handle($registration, User::factory()->inOrganization(Organization::factory()->verified()->create())->create()))
        ->toThrow(AuthorizationException::class);

    $this->travelTo('2027-01-30 08:00:01'); // moins de 48 heures avant 2027-02-01 08:00
    expect(($this->refusal)(fn () => app(CancelSeminarRegistration::class)->handle($registration, $this->manager)))->toBe('seminar.cancellation_closed');

    $this->travelTo('2027-01-30 07:59:59');
    app(CancelSeminarRegistration::class)->handle($registration, $this->manager);
    expect($registration->fresh())->status->toBe(SeminarRegistrationStatus::Cancelled)->cancelled_at->not->toBeNull();
    Notification::assertSentTo($this->owner, SeminarRegistrationUpdated::class, fn ($n) => $n->change === 'cancelled');

    expect(($this->refusal)(fn () => app(CancelSeminarRegistration::class)->handle($registration, $this->owner)))->toBe('seminar_registration.invalid_transition');
});

test('une structure suspendue n’annule plus en ligne', function () {
    $registration = ($this->register)();
    $this->organization->forceFill(['verification_status' => VerificationStatus::Suspended])->save();

    expect(fn () => app(CancelSeminarRegistration::class)->handle($registration, $this->owner))->toThrow(AuthorizationException::class);
});

// --- Présence et attestation ---

test('présence après le début, pour les inscriptions confirmées ; attestation pour les présents seulement', function () {
    $present = registrationAt(SeminarRegistrationStatus::Confirmed, $this->session, $this->organization, ['user_id' => $this->owner->id]);
    $absent = registrationAt(SeminarRegistrationStatus::Confirmed, $this->session, $this->organization);
    $pending = registrationAt(SeminarRegistrationStatus::Pending, $this->session, $this->organization);
    $record = app(RecordSeminarAttendance::class);

    expect(($this->refusal)(fn () => $record->handle($this->session, $this->officer, [$present->uuid])))->toBe('seminar.session_not_started');

    $this->travelTo('2027-02-01 16:00:00');
    expect(fn () => $record->handle($this->session, $this->owner, [$present->uuid]))->toThrow(AuthorizationException::class)
        ->and(fn () => $record->handle($this->session, $this->officer, [(string) Str::uuid()]))->toThrow(ValidationException::class)
        ->and(($this->refusal)(fn () => $record->handle($this->session, $this->officer, [$present->uuid, $pending->uuid])))->toBe('seminar_registration.invalid_transition')
        ->and($present->fresh()->status)->toBe(SeminarRegistrationStatus::Confirmed); // lot refusé en entier

    $other = registrationAt(SeminarRegistrationStatus::Confirmed, SeminarSession::factory()->create(), $this->organization);
    expect(fn () => $record->handle($this->session, $this->officer, [$other->uuid]))->toThrow(ValidationException::class);

    expect($record->handle($this->session, $this->officer, [$present->uuid]))->toBe(1)
        ->and($record->handle($this->session, $this->officer, [$present->uuid]))->toBe(0);

    $present->refresh();
    expect($present)->status->toBe(SeminarRegistrationStatus::Attended)->attended_at->not->toBeNull()
        ->and($present->certificate_path)->toBe("seminars/{$this->session->uuid}/attestation-{$present->uuid}.pdf")
        ->and(Storage::disk('private')->get($present->certificate_path))->toStartWith('%PDF-')
        ->and($present->hasCertificate())->toBeTrue()
        ->and($absent->fresh()->certificate_path)->toBeNull()
        ->and(ActivityLog::query()->where('action', 'seminar_session.attendance_recorded')->latest('id')->first()->changes)->toBe(['count' => 0]);
    Notification::assertSentTo($this->owner, SeminarRegistrationUpdated::class, fn ($n) => $n->change === 'certificate_ready');

    // Attestation refaite à la demande, pour un présent seulement.
    app(RegenerateSeminarCertificate::class)->handle($present, $this->officer);
    expect(ActivityLog::query()->where('action', 'seminar_registration.certificate_generated')->count())->toBe(2)
        ->and(($this->refusal)(fn () => app(RegenerateSeminarCertificate::class)->handle($absent, $this->officer)))->toBe('seminar.no_certificate')
        ->and(fn () => app(RegenerateSeminarCertificate::class)->handle($present, $this->owner))->toThrow(AuthorizationException::class);
});

test('policy : attestation lisible par les membres de la structure et les agents de la formation, 404 ailleurs', function () {
    $registration = registrationAt(SeminarRegistrationStatus::Attended, $this->session, $this->organization);

    expect($this->member->can('downloadCertificate', $registration))->toBeTrue()
        ->and($this->officer->can('downloadCertificate', $registration))->toBeTrue()
        ->and(User::factory()->inOrganization(Organization::factory()->verified()->create())->create()->can('downloadCertificate', $registration))->toBeFalse()
        ->and(User::factory()->staff(StaffRole::Editor)->create()->can('downloadCertificate', $registration))->toBeFalse();
});

// --- Rappel et export ---

test('rappel la veille aux confirmés, un seul par inscription, jamais pour une session annulée', function () {
    $confirmed = registrationAt(SeminarRegistrationStatus::Confirmed, $this->session, $this->organization, ['user_id' => $this->owner->id]);
    registrationAt(SeminarRegistrationStatus::Pending, $this->session, $this->organization);
    $cancelledSession = SeminarSession::factory()->create(['starts_at' => '2027-02-01 10:00:00', 'cancelled_at' => now()]);
    registrationAt(SeminarRegistrationStatus::Confirmed, $cancelledSession, $this->organization);

    expect(app(RemindSeminarParticipants::class)->handle())->toBe(0);

    $this->travelTo('2027-01-31 08:00:00');
    expect(app(RemindSeminarParticipants::class)->handle())->toBe(1)
        ->and(app(RemindSeminarParticipants::class)->handle())->toBe(0)
        ->and($confirmed->fresh()->reminded_at)->not->toBeNull();
    Notification::assertSentToTimes($this->owner, SeminarRegistrationUpdated::class, 1);

    $this->artisan('portail:seminar-reminders')->assertSuccessful();
});

test('export CSV des inscriptions : en-tête, lignes, BOM, séparateur, formules neutralisées ; agents seulement', function () {
    registrationAt(SeminarRegistrationStatus::Confirmed, $this->session, $this->organization, ['participant_name' => '=HYPERLINK("x")', 'participant_email' => 'a@example.ci', 'amount_xof' => 25000]);
    registrationAt(SeminarRegistrationStatus::Cancelled, $this->session, $this->organization, ['participant_name' => 'Koffi; Yao', 'participant_email' => 'b@example.ci']);

    expect(fn () => app(ExportSeminarRegistrations::class)->handle($this->session, $this->owner))->toThrow(AuthorizationException::class);

    $response = app(ExportSeminarRegistrations::class)->handle($this->session, $this->officer);
    ob_start();
    $response->sendContent();
    $csv = (string) ob_get_clean();

    expect($csv)->toStartWith("\xEF\xBB\xBFRéférence;Structure;Participant;")
        ->and($response->headers->get('Content-Type'))->toBe('text/csv; charset=UTF-8')
        ->and($response->headers->get('Content-Disposition'))->toContain('attachment');

    $lines = array_map(fn ($line) => str_getcsv($line, ';', '"', ''), array_values(array_filter(explode("\n", substr($csv, 3)))));
    expect($lines)->toHaveCount(3)
        ->and($lines[0])->toBe(RegistrationExport::header())
        ->and($lines[1][2])->toBe("'=HYPERLINK(\"x\")")
        ->and($lines[1][5])->toBe('Confirmée')
        ->and($lines[1][6])->toBe('25000')
        ->and($lines[2][2])->toBe('Koffi; Yao')
        ->and(ActivityLog::query()->where('action', 'seminar_session.exported')->sole()->changes)->toBe(['rows' => 2]);
});

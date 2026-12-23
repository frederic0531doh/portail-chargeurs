<?php

use App\Actions\Payment\RecordPaymentEvent;
use App\Enums\OrganizationRole;
use App\Enums\PaymentStatus;
use App\Enums\SeminarKind;
use App\Enums\SeminarRegistrationStatus;
use App\Models\Organization;
use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use App\Models\User;
use App\Services\Payment\PaymentEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const SEMINARS_URL = 'http://localhost/espace/carte';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->actingAs($this->owner);
    $this->session = SeminarSession::factory()->create([
        'kind' => SeminarKind::Workshop, 'title_fr' => 'Atelier documents de transport', 'city' => 'San Pedro', 'venue' => 'Salle du port',
        'starts_at' => '2027-02-15 09:00:00', 'ends_at' => '2027-02-15 17:00:00', 'capacity' => 2,
    ]);
    $this->form = fn (array $data = []) => [
        'organization' => $this->organization->uuid, 'participant_name' => 'Koffi Yao', 'participant_email' => 'Koffi.Yao@example.ci',
        'participant_phone' => '+225 07 00 00 00 00', ...$data,
    ];
    $this->register = fn (SeminarSession $session, array $data = []) => $this->post("http://localhost/espace/seminaires/{$session->uuid}/inscriptions", ($this->form)($data));
    $this->registration = fn (array $data = []) => SeminarRegistration::factory()->for($this->organization)->create(['seminar_session_id' => $this->session->id, 'reference' => 'FORM-2027-00001', ...$data]);
});

test('le calendrier montre les sessions publiées, annulées comprises, jamais les sessions non publiées', function () {
    $draft = SeminarSession::factory()->create(['title_fr' => 'Séminaire brouillon', 'is_published' => false]);
    SeminarSession::factory()->create(['title_fr' => 'Colloque logistique', 'kind' => SeminarKind::Conference, 'city' => 'Bouaké', 'starts_at' => '2027-03-01 09:00:00', 'capacity' => null, 'fee_xof' => 15000]);
    SeminarSession::factory()->create(['title_fr' => 'Séminaire importation', 'city' => 'Abidjan', 'starts_at' => '2027-02-20 09:00:00', 'cancelled_at' => now(), 'cancellation_reason' => 'Intervenant indisponible.']);

    $this->get(SEMINARS_URL)->assertOk()
        ->assertSeeInOrder(['Séminaires de formation', 'À venir', 'Mes inscriptions · 0'])
        ->assertSeeInOrder(['Atelier', 'Atelier documents de transport', "Tarif\u{00A0}: [à fournir]", '2 places restantes', "15 févr. 2027, 9\u{00A0}h\u{00A0}00\u{00A0}– 17\u{00A0}h\u{00A0}00", 'San Pedro', 'Salle du port', 'S’inscrire'])
        ->assertSeeInOrder(['Séminaire importation', 'Session annulée', "Motif\u{00A0}: Intervenant indisponible."])
        ->assertSeeInOrder(['Colloque', 'Colloque logistique', "Tarif\u{00A0}: 15\u{00A0}000\u{00A0}FCFA", 'Places non limitées', 'Bouaké'])
        ->assertDontSee('Séminaire brouillon')->assertDontSee('portail.')->assertDontSee('données d’exemple');

    $this->get('http://localhost/en/espace/carte')->assertOk()->assertSee('Upcoming')->assertSee('2 seats left')->assertSee('Unlimited seats')->assertDontSee('portail.');
    $this->get('http://localhost/espace/seminaires')->assertRedirect(SEMINARS_URL.'#seminaires');
    ($this->register)($draft)->assertNotFound();
});

test('le titulaire inscrit un participant : référence, place prise, inscription listée', function () {
    ($this->register)($this->session)->assertRedirect(SEMINARS_URL.'#seminaires')->assertSessionHas('success');

    $registration = $this->organization->seminarRegistrations()->sole();
    expect($registration->status)->toBe(SeminarRegistrationStatus::Pending)->and($registration->participant_email)->toBe('koffi.yao@example.ci')
        ->and($registration->user_id)->toBe($this->owner->id);

    $this->get(SEMINARS_URL)->assertOk()->assertSee('Mes inscriptions · 1')->assertSee('1 place restante')->assertSee('Inscrit')
        ->assertSeeInOrder([$registration->reference, 'Koffi Yao', 'koffi.yao@example.ci', 'Atelier documents de transport', 'En attente', 'En attente de confirmation par l’OIC.'])
        ->assertSee("Annulation en ligne jusqu’au 13 févr. 2027 à 9\u{00A0}h\u{00A0}00");
});

test('une saisie invalide rouvre le formulaire de la session, erreurs sous les champs', function () {
    ($this->register)($this->session, ['participant_name' => '', 'participant_email' => 'pas-un-email'])
        ->assertRedirect(SEMINARS_URL.'?inscription='.$this->session->uuid.'#inscription');

    // La page rouverte, avant toute lecture des erreurs par une assertion (qui les retire de la session).
    $this->get(SEMINARS_URL.'?inscription='.$this->session->uuid)->assertOk()
        ->assertSee('action="http://localhost/espace/seminaires/'.$this->session->uuid.'/inscriptions"', false)
        ->assertSee('value="pas-un-email"', false)->assertSee('Saisissez une adresse e-mail valide, comme nom@exemple.ci.')
        ->assertSee('aria-describedby="f-participant-email-aide f-participant-email-erreur"', false)
        ->assertSee('Le champ nom du participant est obligatoire.');
    expect(SeminarRegistration::query()->count())->toBe(0);
});

test('session complète : plus de bouton, inscription refusée avec l’explication', function () {
    SeminarRegistration::factory()->count(2)->create(['seminar_session_id' => $this->session->id]);

    $this->get(SEMINARS_URL)->assertSee('Complet')->assertDontSee('S’inscrire');
    ($this->register)($this->session)->assertRedirect(SEMINARS_URL.'?inscription='.$this->session->uuid.'#inscription');
    $this->get(SEMINARS_URL.'?inscription='.$this->session->uuid)->assertSee('role="alert">'.e(__('domain.seminar_full')).'</p>', false);
    ($this->register)($this->session)->assertSessionHasErrors(['inscription' => __('domain.seminar_full')]);
    expect($this->organization->seminarRegistrations()->count())->toBe(0);
});

test('doublon : un même e-mail ne s’inscrit qu’une fois, erreur sous le champ et saisie gardée', function () {
    SeminarRegistration::factory()->create(['seminar_session_id' => $this->session->id, 'participant_email' => 'koffi.yao@example.ci']);

    ($this->register)($this->session)->assertSessionHasErrors(['participant_email' => __('domain.seminar_already_registered')])
        ->assertSessionHasInput('participant_name', 'Koffi Yao');
    expect($this->organization->seminarRegistrations()->count())->toBe(0);
});

test('structure non vérifiée : calendrier consultable, inscription fermée et expliquée', function () {
    $organization = Organization::factory()->create();
    $this->actingAs(User::factory()->inOrganization($organization)->create());

    $this->get(SEMINARS_URL)->assertOk()->assertSee('Atelier documents de transport')->assertDontSee('S’inscrire')
        ->assertSee(__('portail.seminars.blocked.pending'));
    $this->post("http://localhost/espace/seminaires/{$this->session->uuid}/inscriptions", ($this->form)(['organization' => $organization->uuid]))->assertForbidden();
});

test('un membre « agent » voit les inscriptions sans bouton et reçoit 403', function () {
    $registration = ($this->registration)(['amount_xof' => 15000]);
    $this->actingAs(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());

    $this->get(SEMINARS_URL)->assertOk()->assertSee('FORM-2027-00001')->assertDontSee('S’inscrire')
        ->assertDontSee('Annuler l’inscription')->assertDontSee('Payer en ligne')->assertSee(__('portail.seminars.blocked.role'));
    ($this->register)($this->session)->assertForbidden();
    $this->post("http://localhost/espace/seminaires/inscriptions/{$registration->uuid}/annulation")->assertForbidden();
    $this->post("http://localhost/espace/seminaires/inscriptions/{$registration->uuid}/paiement", ['organization' => $this->organization->uuid, 'cle' => (string) Str::uuid()])->assertForbidden();
});

test('annulation avant la date limite : inscription annulée, place libérée', function () {
    $registration = ($this->registration)();

    $this->post("http://localhost/espace/seminaires/inscriptions/{$registration->uuid}/annulation")
        ->assertRedirect(SEMINARS_URL.'#seminaires')->assertSessionHas('success', 'Inscription FORM-2027-00001 annulée.')->assertSessionHas('seminar_tab', 'mine');

    expect($registration->fresh()->status)->toBe(SeminarRegistrationStatus::Cancelled);
    $this->get(SEMINARS_URL)->assertSee('2 places restantes')->assertSee('Annulée')->assertDontSee('Annuler l’inscription');
});

test('annulation après la date limite : bouton retiré, envoi refusé', function () {
    $this->session->forceFill(['starts_at' => '2027-01-11 09:00:00', 'ends_at' => null])->save();
    $registration = ($this->registration)();

    $this->get(SEMINARS_URL)->assertSee("Délai d’annulation en ligne passé\u{00A0}: contactez l’OIC.")->assertDontSee('Annuler l’inscription');
    $this->post("http://localhost/espace/seminaires/inscriptions/{$registration->uuid}/annulation")->assertSessionHas('error', __('domain.seminar_cancellation_closed'));
    expect($registration->fresh()->status)->toBe(SeminarRegistrationStatus::Pending);
});

test('session payante : paiement en ligne, puis inscription confirmée', function () {
    $this->session->forceFill(['fee_xof' => 15000])->save();
    ($this->register)($this->session);
    $registration = $this->organization->seminarRegistrations()->sole();

    $this->get(SEMINARS_URL)->assertSee("Montant à payer\u{00A0}: 15\u{00A0}000\u{00A0}FCFA")->assertSee('Payer en ligne');
    $this->post("http://localhost/espace/seminaires/inscriptions/{$registration->uuid}/paiement", ['organization' => $this->organization->uuid, 'cle' => (string) Str::uuid()])
        ->assertRedirect(SEMINARS_URL.'#seminaires');
    $payment = $registration->payments()->sole();
    $this->get(SEMINARS_URL)->assertSee('Reprendre le paiement')->assertSee(__('portail.bsc.payment.simulated'));

    app(RecordPaymentEvent::class)->handle('fake', new PaymentEvent($payment->provider_reference, PaymentStatus::Paid, 15000));
    expect($registration->fresh()->status)->toBe(SeminarRegistrationStatus::Confirmed);
    $this->get(SEMINARS_URL)->assertSee('Confirmée')->assertSee('Paiement reçu.')->assertDontSee('Payer en ligne')
        ->assertSee("Inscription payée\u{00A0}: son annulation se fait auprès de l’OIC.")->assertDontSee('Annuler l’inscription');
});

test('attestation : téléchargée par un participant présent, par une adresse signée', function () {
    Storage::disk('private')->put('seminars/attestation.pdf', '%PDF-1.4 test');
    $registration = ($this->registration)(['status' => SeminarRegistrationStatus::Attended, 'certificate_path' => 'seminars/attestation.pdf']);

    $html = $this->get(SEMINARS_URL)->assertSee('Télécharger l’attestation')->getContent();
    preg_match('#href="(http://localhost/espace/seminaires/inscriptions/[^"]+/attestation\?[^"]+)"#', $html, $link);

    $this->get(html_entity_decode($link[1]))->assertOk()->assertDownload('attestation-form-2027-00001.pdf');
    $this->get("http://localhost/espace/seminaires/inscriptions/{$registration->uuid}/attestation")->assertSessionHas('error', __('portail.bsc.flash.link_expired'));
});

test('attestation : refusée à un participant non présent', function () {
    $registration = ($this->registration)(['status' => SeminarRegistrationStatus::Confirmed]);

    $this->get(SEMINARS_URL)->assertDontSee('Télécharger l’attestation');
    $this->get(URL::temporarySignedRoute('app.seminars.certificate', now()->addMinutes(5), ['registration' => $registration->uuid]))
        ->assertRedirect(SEMINARS_URL.'#seminaires')->assertSessionHas('error', __('domain.seminar_no_certificate'));
});

test('une autre structure ne voit ni ne touche les inscriptions', function () {
    Storage::disk('private')->put('seminars/attestation.pdf', '%PDF-1.4 test');
    $registration = ($this->registration)(['participant_name' => 'Awa Secret', 'status' => SeminarRegistrationStatus::Attended, 'certificate_path' => 'seminars/attestation.pdf']);
    $pending = SeminarRegistration::factory()->for($this->organization)->create(['seminar_session_id' => $this->session->id]);

    $other = Organization::factory()->verified()->create();
    $this->actingAs(User::factory()->inOrganization($other)->create());

    $this->get(SEMINARS_URL)->assertOk()->assertSee('Mes inscriptions · 0')->assertDontSee('Awa Secret')->assertDontSee('FORM-2027-00001');
    $this->post("http://localhost/espace/seminaires/inscriptions/{$pending->uuid}/annulation")->assertNotFound();
    $this->get(URL::temporarySignedRoute('app.seminars.certificate', now()->addMinutes(5), ['registration' => $registration->uuid]))->assertNotFound();
    expect($pending->fresh()->status)->toBe(SeminarRegistrationStatus::Pending);
});

test('le menu latéral compte les inscriptions en cours et mène aux séminaires', function () {
    ($this->registration)();

    $this->get(SEMINARS_URL)->assertSee('href="'.SEMINARS_URL.'#seminaires"', false)->assertSee('href="'.SEMINARS_URL.'#observatoire"', false)
        ->assertSee('1 dossier en cours');
});

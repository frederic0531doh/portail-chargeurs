<?php

use App\Enums\ConvoyStatus;
use App\Enums\DutStatus;
use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Enums\OrganizationRole;
use App\Enums\PaymentStatus;
use App\Enums\VerificationStatus;
use App\Models\Convoy;
use App\Models\FieldRequest;
use App\Models\Organization;
use App\Models\Parking;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const FIELD_URL = 'http://localhost/espace/terrain';
const FIELD_URL_EN = 'http://localhost/en/espace/terrain';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-19 10:42:00');
    $this->seed(CatalogSeeder::class);
    $this->organization = Organization::factory()->verified()->create();
    $this->user = User::factory()->inOrganization($this->organization)->create();
    $this->actingAs($this->user);
    $this->parking = Parking::factory()->create(['name' => 'Zone portuaire de San Pedro', 'capacity' => 50]);

    $this->as = fn (OrganizationRole $role) => $this->actingAs(User::factory()->inOrganization($this->organization, $role)->create());
    /** Saisie telle que l'envoie le formulaire d'une réservation de parc. */
    $this->parkingForm = fn (array $data = []) => [
        'organization' => $this->organization->uuid,
        'cle' => (string) Str::uuid(),
        'requested_for' => '2026-12-22',
        'requested_time' => '06:00',
        'details' => ['parking_uuid' => $this->parking->uuid, 'trucks_count' => '4', 'plates' => ' 1234 ab 01, 5678 cd 01 ', 'dut_uuid' => ''],
        ...$data,
    ];
    $this->page = fn (FieldRequest $request) => FIELD_URL.'/demandes/'.$request->uuid;
});

test('chaque onglet reprend le formulaire, les encadrés et les conseils de la maquette', function (string $segment, array $texts) {
    $this->get(FIELD_URL.'/'.$segment)->assertOk()->assertSeeInOrder($texts)
        ->assertSee('Mes demandes de terrain')->assertSee('Historique des demandes')->assertSee('Enregistrer le brouillon')
        ->assertSee('aria-current="page"', false)->assertDontSee('Données d’exemple')->assertDontSee('portail.');
    $this->get(FIELD_URL_EN.'/'.$segment)->assertOk()->assertSee('Save draft')->assertDontSee('portail.');
})->with([
    'parcs' => ['parcs', ['Réserver une place de stationnement', 'Formalités avant le départ', 'Parc', 'Zone portuaire de San Pedro', 'Date d’arrivée', 'Heure d’arrivée', 'Nombre de camions', 'Immatriculations', 'Séparées par des virgules', 'DUT associé', 'Réserver', 'Parc · Zone portuaire de San Pedro', 'Ouvert', 'Places disponibles', '50 sur 50', 'Présentez le DUT à l’entrée du parc', '[Tarifs à préciser par l’OIC]']],
    'entrepôt' => ['entrepot', ['Demander un stockage en entrepôt réel sous douane', 'Nature de la marchandise', 'BSC associé', 'Poids (t)', 'Volume (m³)', 'Date d’entrée', 'Durée prévue', '3 mois', 'Plus de 6 mois', 'Envoyer la demande', 'Capacité disponible', '[Surface ou volume libre à renseigner]', 'Sortie des marchandises par lots']],
    'transit' => ['transit', ['Demander un transit sous régime IM 7', 'N° de déclaration', 'Lieu de départ', 'Terminal, quai…', 'Entrepôt de destination', 'Entrepôt réel sous douane de l’OIC', 'Autre entrepôt agréé', 'Date souhaitée', 'Nombre de conteneurs', 'Délai de prise en charge', '[Délai à préciser par l’OIC]', 'Régime IM 7 (ex D11)']],
    'escorte' => ['escorte', ['Demander une escorte', 'Convoi ou DUT', 'Nouveau convoi', 'Lieu de départ', 'Lieu d’arrivée', 'Date de départ', 'Heure de départ', 'Nombre de véhicules', 'Nature de la marchandise', 'Demander l’escorte', 'Prochaine escorte', 'Aucune escorte prévue.', 'Couplée à la géolocalisation des convois']],
]);

test('l’adresse sans service ouvre l’escorte, comme la maquette', function () {
    $this->get(FIELD_URL)->assertOk()->assertSee('Demander une escorte')->assertSee('action="'.FIELD_URL.'/escorte"', false);
});

test('parcours complet : réservation envoyée, fiche, historique et annulation', function () {
    $this->post(FIELD_URL.'/parcs', [...($this->parkingForm)(), 'suite' => 'envoyer'])
        ->assertRedirect(($this->page)($request = FieldRequest::sole()))->assertSessionHas('success', 'Votre demande est envoyée à l’OIC.');
    expect($request)->type->toBe(FieldRequestType::Parking)->status->toBe(FieldRequestStatus::Submitted)
        ->organization_id->toBe($this->organization->id)->created_by->toBe($this->user->id)
        ->and($request->details)->toBe(['parking_id' => $this->parking->id, 'trucks_count' => 4, 'plates' => ['1234 AB 01', '5678 CD 01']])
        ->and($request->requested_for->toDateTimeString())->toBe('2026-12-22 06:00:00');

    $page = ($this->page)($request);
    $this->get($page)->assertOk()->assertSee($request->reference)->assertSee('À confirmer')->assertSee("Demande envoyée\u{00A0}: l’OIC va l’étudier.")
        ->assertSee('1234 AB 01, 5678 CD 01')->assertSee("22 déc. 2026, 6\u{00A0}h\u{00A0}00")->assertSee($page.'/annulation"', false)
        ->assertDontSee('/modification"', false)->assertDontSee('/envoi"', false)->assertDontSee('/paiement"', false)->assertDontSee('portail.');
    $this->get(FIELD_URL.'/escorte')->assertSee('href="'.$page.'"', false)->assertSee('PARC')
        ->assertSee('4 camions · Zone portuaire de San Pedro')->assertSee("22 déc. 2026, 6\u{00A0}h\u{00A0}00");
    $this->get('http://localhost/espace')->assertSee('href="'.$page.'"', false);

    $this->post($page.'/annulation')->assertRedirect($page)->assertSessionHas('success');
    expect($request->refresh()->status)->toBe(FieldRequestStatus::Cancelled);
    $this->get($page)->assertSee('Cette demande est annulée.')->assertSee('Nouvelle demande')->assertDontSee('/annulation"', false);
});

test('un brouillon incomplet s’enregistre, se reprend, puis s’envoie une fois complété', function () {
    $this->post(FIELD_URL.'/entrepot', ['organization' => $this->organization->uuid, 'details' => ['goods' => 'Pièces détachées', 'weight_t' => '12,5'], 'suite' => 'brouillon'])
        ->assertRedirect(($this->page)($request = FieldRequest::sole()).'/modification')->assertSessionHas('success');
    expect($request)->type->toBe(FieldRequestType::BondedWarehouse)->status->toBe(FieldRequestStatus::Draft)
        ->and($request->details)->toBe(['goods' => 'Pièces détachées', 'weight_t' => 12.5]);
    $page = ($this->page)($request);

    $this->get($page.'/modification')->assertOk()->assertSee('Modifier la demande '.$request->reference)
        ->assertSee('value="Pièces détachées"', false)->assertSee('value="12,5"', false)->assertSee("Brouillon enregistré à 10\u{00A0}h\u{00A0}42");
    $this->get($page)->assertSee("Il manque, pour l’envoi\u{00A0}:")->assertSee('Date d’entrée, Durée prévue')->assertSee($page.'/modification"', false);

    $this->post($page.'/envoi')->assertRedirect($page.'/modification')->assertSessionHasErrors(['requested_for', 'details.duration']);
    expect($request->refresh()->status)->toBe(FieldRequestStatus::Draft);

    $this->put($page.'/modification', ['requested_for' => '2026-12-28', 'details' => ['goods' => 'Pièces détachées', 'weight_t' => '12,5', 'volume_m3' => '', 'duration' => 'three_months', 'bsc_uuid' => ''], 'suite' => 'envoyer'])
        ->assertRedirect($page)->assertSessionHas('success');
    expect($request->refresh())->status->toBe(FieldRequestStatus::Submitted)->and($request->details['duration'])->toBe('three_months');
    $this->get($page.'/modification')->assertRedirect($page);
    $this->get($page)->assertSee('Pièces détachées · 12,5'."\u{00A0}t".' · 3 mois');
});

test('un même formulaire envoyé deux fois ne crée qu’une demande', function () {
    $form = [...($this->parkingForm)(), 'suite' => 'brouillon'];
    $this->post(FIELD_URL.'/parcs', $form);
    $this->post(FIELD_URL.'/parcs', [...$form, 'details' => [...$form['details'], 'trucks_count' => '5']]);

    expect(FieldRequest::sole()->details['trucks_count'])->toBe(5);
});

test('les erreurs de saisie s’affichent sous chaque champ et gardent la saisie', function () {
    $this->from(FIELD_URL.'/parcs')->post(FIELD_URL.'/parcs', [...($this->parkingForm)(['details' => [
        'parking_uuid' => $this->parking->uuid, 'trucks_count' => '0', 'plates' => '1234 AB 01, 1234 ab 01',
    ]]), 'suite' => 'brouillon'])->assertRedirect(FIELD_URL.'/parcs');
    $this->assertDatabaseCount('field_requests', 0);

    // La page suivante lit les erreurs (assertSessionHasErrors les consommerait).
    $this->get(FIELD_URL.'/parcs')->assertSee('Chaque immatriculation ne doit figurer qu’une fois.')->assertSee('Le champ nombre de camions doit être d’au moins 1.')
        ->assertSee('value="1234 AB 01, 1234 ab 01"', false)->assertSee('aria-invalid="true"', false);
});

test('l’envoi contrôle les champs exigés ; une date passée ramène au brouillon enregistré', function () {
    $this->from(FIELD_URL.'/transit')->post(FIELD_URL.'/transit', ['organization' => $this->organization->uuid, 'details' => ['from_location' => 'Quai 3'], 'suite' => 'envoyer'])
        ->assertRedirect(FIELD_URL.'/transit')->assertSessionHasErrors(['requested_for', 'details.declaration_number', 'details.to_warehouse']);
    $this->assertDatabaseCount('field_requests', 0);

    $this->post(FIELD_URL.'/parcs', [...($this->parkingForm)(['requested_for' => '2026-12-18']), 'suite' => 'envoyer'])
        ->assertRedirect(($this->page)($request = FieldRequest::sole()).'/modification')->assertSessionHasErrors(['requested_for' => 'La date souhaitée est passée.']);
    expect($request->status)->toBe(FieldRequestStatus::Draft);
});

test('l’escorte se lie à un convoi pas encore parti ou à un DUT, en un seul choix', function () {
    $convoy = Convoy::factory()->for($this->organization)->create(['reference' => 'CV-0412']);
    $dut = dutAt(DutStatus::Issued, $this->organization, ['convoy_id' => $convoy->id]);
    $loose = dutAt(DutStatus::Issued, $this->organization);
    Convoy::factory()->for($this->organization)->status(ConvoyStatus::EnRoute)->create(['reference' => 'CV-0398']);

    $this->get(FIELD_URL.'/escorte')->assertSee('value="convoy:'.$convoy->uuid.'"', false)->assertSee('CV-0412 · '.$dut->reference)
        ->assertSee('value="dut:'.$loose->uuid.'"', false)->assertDontSee('CV-0398');

    $form = ['organization' => $this->organization->uuid, 'requested_for' => '2026-12-23', 'requested_time' => '06:00', 'escort_link' => 'convoy:'.$convoy->uuid,
        'details' => ['from' => 'Abidjan', 'to' => 'Bouaké', 'vehicles_count' => '5', 'goods' => 'Ciment']];
    $this->post(FIELD_URL.'/escorte', [...$form, 'suite' => 'envoyer'])->assertSessionHasNoErrors();
    $request = FieldRequest::sole();
    expect($request)->convoy_id->toBe($convoy->id)->dut_document_id->toBeNull()->status->toBe(FieldRequestStatus::Submitted);
    $this->get(FIELD_URL.'/escorte')->assertSee('Convoi CV-0412 · 5 véhicules · Abidjan → Bouaké')
        ->assertSee('CV-0412 · départ 23 déc. 2026', false)->assertSee('À confirmer');

    $this->post(FIELD_URL.'/escorte', [...$form, 'cle' => (string) Str::uuid(), 'escort_link' => 'dut:'.$loose->uuid, 'suite' => 'brouillon']);
    expect(FieldRequest::latest('id')->first())->dut_document_id->toBe($loose->id)->convoy_id->toBeNull();

    $this->from(FIELD_URL.'/escorte')->post(FIELD_URL.'/escorte', [...$form, 'cle' => (string) Str::uuid(), 'escort_link' => 'convoy:'.Str::uuid(), 'suite' => 'brouillon'])
        ->assertRedirect(FIELD_URL.'/escorte');
    $this->get(FIELD_URL.'/escorte')->assertSee('f-escort-link-erreur', false)->assertSee('Choisissez un convoi de votre structure');
});

test('un membre simple prépare une demande sans pouvoir l’envoyer, et sait pourquoi', function () {
    ($this->as)(OrganizationRole::Agent);
    $this->get(FIELD_URL.'/parcs')->assertSee('reviennent au titulaire')->assertDontSee('value="envoyer"', false);

    $this->post(FIELD_URL.'/parcs', [...($this->parkingForm)(), 'suite' => 'brouillon'])->assertSessionHasNoErrors();
    $page = ($this->page)($request = FieldRequest::sole());
    $this->get($page)->assertSee('reviennent au titulaire')->assertDontSee('/envoi"', false)->assertSee('/annulation"', false);
    $this->post($page.'/envoi')->assertForbidden();
    expect($request->refresh()->status)->toBe(FieldRequestStatus::Draft);

    $sent = fieldRequestAt(FieldRequestStatus::Submitted, $this->organization);
    $this->get(($this->page)($sent))->assertDontSee('/annulation"', false);
    $this->post(($this->page)($sent).'/annulation')->assertForbidden();
});

test('une structure suspendue consulte ses demandes sans formulaire actif', function () {
    $this->organization->forceFill(['verification_status' => VerificationStatus::Suspended])->save();

    $this->get(FIELD_URL.'/parcs')->assertOk()->assertSee('suspendue')->assertDontSee('value="brouillon"', false);
});

test('une demande d’une autre structure est introuvable, dans les pages et dans les actions', function () {
    $other = fieldRequestAt(FieldRequestStatus::Draft, Organization::factory()->verified()->create());
    $page = ($this->page)($other);

    foreach (['', '/modification'] as $path) {
        $this->get($page.$path)->assertNotFound();
    }
    foreach (['envoi', 'annulation', 'paiement'] as $path) {
        $this->post($page.'/'.$path, ['cle' => (string) Str::uuid()])->assertNotFound();
    }
    $this->put($page.'/modification', ['details' => ['trucks_count' => '9']])->assertNotFound();

    $this->get(FIELD_URL.'/parcs')->assertDontSee($other->reference);
    expect($other->refresh())->status->toBe(FieldRequestStatus::Draft)->and($other->details['trucks_count'])->toBe(2);
});

test('la création refuse un formulaire affiché pour une autre structure', function () {
    $this->post(FIELD_URL.'/parcs', [...($this->parkingForm)(), 'organization' => null, 'suite' => 'brouillon'])->assertSessionHasErrors('organization');
    $this->assertDatabaseCount('field_requests', 0);
});

test('une demande envoyée ne se modifie plus et ne s’annule plus le jour souhaité', function () {
    $request = fieldRequestAt(FieldRequestStatus::Confirmed, $this->organization, data: ['requested_for' => now()->setTime(8, 0)]);
    $page = ($this->page)($request);

    $this->get($page.'/modification')->assertRedirect($page)->assertSessionHas('info');
    $this->get($page)->assertSee('ne peut plus être annulée en ligne')->assertDontSee('/annulation"', false);
    $this->from($page)->post($page.'/annulation')->assertRedirect($page)->assertSessionHas('error');
    expect($request->refresh()->status)->toBe(FieldRequestStatus::Confirmed);
});

test('une demande refusée montre le motif de l’OIC', function () {
    $request = fieldRequestAt(FieldRequestStatus::Rejected, $this->organization, data: ['rejection_reason' => 'Parc complet ce jour-là']);

    $this->get(($this->page)($request))->assertOk()->assertSee('Refusée')->assertSee('Parc complet ce jour-là')->assertSee('Nouvelle demande');
});

test('les frais fixés par l’OIC se paient depuis la fiche', function () {
    $request = fieldRequestAt(FieldRequestStatus::Confirmed, $this->organization, data: ['amount_xof' => 15000]);
    $page = ($this->page)($request);

    $this->get($page)->assertSee("15\u{00A0}000\u{00A0}FCFA")->assertSee($page.'/paiement"', false);
    $this->post($page.'/paiement', ['cle' => (string) Str::uuid()])->assertRedirect($page.'#paiement');
    expect(Payment::sole())->amount_xof->toBe(15000)->status->toBe(PaymentStatus::Pending);
    $this->get($page)->assertSee('Paiement simulé')->assertSee('Reprendre le paiement');

    $free = fieldRequestAt(FieldRequestStatus::Confirmed, $this->organization);
    $this->get(($this->page)($free))->assertSee('Aucun frais à payer en ligne')->assertDontSee('/paiement"', false);
});

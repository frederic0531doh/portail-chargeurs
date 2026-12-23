<?php

use App\Actions\Payment\RecordPaymentEvent;
use App\Actions\Payment\StartPayment;
use App\Actions\ShipperCard\GenerateShipperCardPdf;
use App\Enums\OrganizationRole;
use App\Enums\PaymentStatus;
use App\Enums\ShipperCardStatus;
use App\Models\Organization;
use App\Models\ShipperCard;
use App\Models\User;
use App\Services\Payment\PaymentEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const CARD_URL = 'http://localhost/espace/carte';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Société Ivoire Négoce', 'ncc' => 'NCC-SECRET-42']);
    $this->owner = User::factory()->inOrganization($this->organization)->create(['name' => 'Awa Titulaire']);
    $this->actingAs($this->owner);
    $this->form = fn (array $data = []) => ['organization' => $this->organization->uuid, 'cle' => (string) Str::uuid(), ...$data];
});

test('sans carte : visuel sans numéro, demande proposée au titulaire, mentions à fournir', function () {
    $this->get(CARD_URL)->assertOk()
        ->assertSeeInOrder(['Accompagnement', 'Carte du chargeur et services d’accompagnement', 'Société Ivoire Négoce', 'N° attribué à l’émission', 'validité fixée à l’émission', 'QR code à l’émission'])
        ->assertSeeInOrder(['Statut de la carte', 'Aucune carte', 'Votre structure n’a pas encore de carte du chargeur', 'Utilisateurs', '1 compte rattaché', 'Documents'])
        ->assertSee('action="'.CARD_URL.'/demande"', false)->assertSee('Demander la carte')
        ->assertSee('[Modalités et tarif d’adhésion à confirmer par l’OIC]')
        ->assertSee('id="sysanev"', false)->assertSee('id="seminaires"', false)->assertSee('id="observatoire"', false)
        ->assertDontSee('Demander le renouvellement')->assertDontSee('Télécharger (PDF)')->assertDontSee('portail.')
        ->assertDontSee(__('portail.draft_text'));

    $this->get('http://localhost/en/espace/carte')->assertOk()->assertSee('Request the card')->assertSee('No card')->assertDontSee('portail.');
});

test('le titulaire demande la carte : demande en cours, sans montant tant que le tarif est inconnu', function () {
    $this->post(CARD_URL.'/demande', ($this->form)())->assertRedirect(CARD_URL)
        ->assertSessionHas('success', 'Votre demande de carte est envoyée à l’OIC.');

    $card = $this->organization->shipperCards()->sole();
    expect($card->status)->toBe(ShipperCardStatus::Pending)->and($card->hasOpenRequest())->toBeTrue();

    $this->get(CARD_URL)->assertOk()
        ->assertSeeInOrder(['En attente', 'Votre demande de carte est envoyée à l’OIC.', 'Demande envoyée le', '10 janv. 2027'])
        ->assertSee('L’OIC traite votre demande. Aucun paiement en ligne n’est demandé')
        ->assertDontSee('Montant à payer')->assertDontSee('Payer en ligne')->assertDontSee('action="'.CARD_URL.'/demande"', false);

    $this->post(CARD_URL.'/demande', ($this->form)())->assertSessionHas('error');
    expect(ShipperCard::query()->count())->toBe(1);
});

test('avec un tarif : la demande se paie en ligne, puis attend l’OIC', function () {
    config(['portail.settings.shipper_card.fee_xof' => 25000]);
    $this->post(CARD_URL.'/demande', ($this->form)())->assertRedirect(CARD_URL);
    $card = $this->organization->shipperCards()->sole();

    $this->get(CARD_URL)->assertSee("Montant à payer\u{00A0}:")->assertSee("25\u{00A0}000\u{00A0}FCFA")->assertSee('Payer en ligne')
        ->assertSee("Tarif\u{00A0}: 25\u{00A0}000\u{00A0}FCFA")->assertSee("Durée de validité\u{00A0}: [à fournir]");

    $this->post(CARD_URL.'/paiement', ($this->form)())->assertRedirect(CARD_URL.'#paiement');
    $payment = $card->payments()->sole();
    $this->get(CARD_URL)->assertSee('Reprendre le paiement')->assertSee('Paiement simulé');

    app(RecordPaymentEvent::class)->handle('fake', new PaymentEvent($payment->provider_reference, PaymentStatus::Paid, 25000));
    $this->get(CARD_URL)->assertSee("Paiement reçu\u{00A0}: l’OIC prépare votre carte.")->assertDontSee('Payer en ligne')->assertDontSee('Reprendre le paiement');
});

test('carte active : numéro, validité, jours restants, QR code, renouvellement et PDF', function () {
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['number' => 'OIC-2027-0001', 'expires_at' => ShipperCard::endOfDay('2027-12-31')]);
    app(GenerateShipperCardPdf::class)->handle($card);

    $html = $this->get(CARD_URL)->assertOk()
        ->assertSeeInOrder(['Société Ivoire Négoce', 'N° OIC-2027-0001', 'valide jusqu’au 31 déc. 2027', 'Active', '355 jours'])
        ->assertSeeInOrder(['Votre carte est valable.', 'Émise le', '10 janv. 2027', 'Échéance', '31 déc. 2027', 'Jours restants', '355 jours'])
        ->assertSee('alt="QR code de vérification de la carte OIC-2027-0001"', false)->assertSee('src="data:image/svg+xml;base64,', false)
        ->assertSee('action="'.CARD_URL.'/renouvellement"', false)->assertSee('Demander le renouvellement')
        ->assertSee('Télécharger (PDF)')->assertSee('href="'.route('verify.card', $card->qr_token).'"', false)
        ->getContent();

    preg_match('#href="(http://localhost/espace/carte/pdf\?[^"]+)"#', $html, $link);
    $this->get(html_entity_decode($link[1]))->assertOk()->assertDownload('carte-chargeur-oic-2027-0001.pdf');
    $this->get(CARD_URL.'/pdf')->assertRedirect(CARD_URL)->assertSessionHas('error');
});

test('carte bientôt expirée : statut « À renouveler » et jours restants', function () {
    cardAt(ShipperCardStatus::Expiring, $this->organization, ['expires_at' => ShipperCard::endOfDay('2027-01-30')]);

    $this->get(CARD_URL)->assertOk()->assertSee('À renouveler')->assertSee('20 jours')
        ->assertSee("Votre carte arrive bientôt à échéance\u{00A0}: pensez à la renouveler.")
        ->assertSee('Demander le renouvellement')->assertSee('Le PDF de la carte est en cours de préparation.');
});

test('carte expirée : échue, renouvellement possible, aucun PDF', function () {
    cardAt(ShipperCardStatus::Expired, $this->organization, ['issued_at' => '2026-01-01 09:00:00', 'expires_at' => ShipperCard::endOfDay('2027-01-05')]);

    $this->get(CARD_URL)->assertOk()->assertSee('Expirée')->assertSee('échue le 5 janv. 2027')->assertSee('Échue depuis 5 jours')
        ->assertSee('Votre carte est échue')->assertSee('Demander le renouvellement')
        ->assertSee('Le PDF n’est fourni que pour une carte en cours de validité.')->assertDontSee('Télécharger (PDF)');
    $this->get(URL::temporarySignedRoute('app.card.pdf', now()->addMinutes(5)))->assertNotFound();
});

test('carte suspendue : motif affiché, ni renouvellement ni PDF', function () {
    cardAt(ShipperCardStatus::Suspended, $this->organization, ['suspension_reason' => 'Pièces de la structure à mettre à jour.']);

    $this->get(CARD_URL)->assertOk()->assertSee('Suspendue')
        ->assertSee('Votre carte est suspendue par l’OIC')->assertSee("Motif\u{00A0}: Pièces de la structure à mettre à jour.")
        ->assertDontSee('Demander le renouvellement')->assertDontSee('Télécharger (PDF)');
    $this->post(CARD_URL.'/renouvellement', ($this->form)())->assertSessionHas('error');
});

test('demande refusée : motif affiché, sans numéro, QR code ni PDF, nouvelle demande possible', function () {
    $card = cardAt(ShipperCardStatus::Refused, $this->organization, ['number' => null, 'qr_token' => null, 'issued_at' => null, 'expires_at' => null, 'refusal_reason' => 'Pièce RCCM illisible.']);

    $this->get(CARD_URL)->assertOk()->assertSee('Demande refusée')->assertSee('N° attribué à l’émission')->assertSee('QR code à l’émission')
        ->assertSee('L’OIC a refusé votre demande de carte.')->assertSee("Motif\u{00A0}: Pièce RCCM illisible.")
        ->assertSee('action="'.CARD_URL.'/demande"', false)->assertSee('Envoyer une nouvelle demande')
        ->assertDontSee('Télécharger (PDF)')->assertDontSee('Voir la page de vérification')->assertDontSee('src="data:image/svg+xml;base64,', false);

    $this->post(CARD_URL.'/demande', ($this->form)())->assertRedirect(CARD_URL)->assertSessionHas('success');
    expect($card->fresh())->status->toBe(ShipperCardStatus::Pending)->refusal_reason->toBeNull();
    $this->get(CARD_URL)->assertDontSee('Pièce RCCM illisible.')->assertDontSee('Envoyer une nouvelle demande');
});

test('demande refusée : un membre « agent » lit le motif sans pouvoir redemander', function () {
    cardAt(ShipperCardStatus::Refused, $this->organization, ['number' => null, 'qr_token' => null, 'refusal_reason' => 'Pièce RCCM illisible.']);
    $this->actingAs(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());

    $this->get(CARD_URL)->assertOk()->assertSee('Pièce RCCM illisible.')->assertDontSee('Envoyer une nouvelle demande')
        ->assertSee('Avec votre rôle, vous consultez la carte.');
    $this->post(CARD_URL.'/demande', ($this->form)())->assertForbidden();
});

test('renouvellement clos par l’OIC : motif affiché, nouveau renouvellement possible', function () {
    cardAt(ShipperCardStatus::Expiring, $this->organization, ['expires_at' => ShipperCard::endOfDay('2027-02-15'), 'requested_at' => null, 'refusal_reason' => 'Demande faite en double.']);

    $this->get(CARD_URL)->assertOk()->assertSee('À renouveler')->assertSee('L’OIC a clos votre dernière demande de renouvellement.')
        ->assertSee("Motif\u{00A0}: Demande faite en double.")->assertSee('Demander le renouvellement');

    $this->post(CARD_URL.'/renouvellement', ($this->form)())->assertRedirect(CARD_URL);
    $this->get(CARD_URL)->assertDontSee('Demande faite en double.')->assertSee('Votre demande de renouvellement est envoyée à l’OIC.');
});

test('le titulaire demande le renouvellement, une seule fois', function () {
    $card = cardAt(ShipperCardStatus::Expiring, $this->organization, ['expires_at' => ShipperCard::endOfDay('2027-02-15')]);

    $this->post(CARD_URL.'/renouvellement', ($this->form)())->assertRedirect(CARD_URL)
        ->assertSessionHas('success', 'Votre demande de renouvellement est envoyée à l’OIC.');
    expect($card->fresh()->hasOpenRequest())->toBeTrue()->and($card->fresh()->status)->toBe(ShipperCardStatus::Expiring);

    $this->get(CARD_URL)->assertSee('Votre demande de renouvellement est envoyée à l’OIC.')->assertSee('Demande envoyée le')
        ->assertDontSee('action="'.CARD_URL.'/renouvellement"', false);
    $this->post(CARD_URL.'/renouvellement', ($this->form)())->assertSessionHas('error', __('domain.shipper_card_renewal_pending'));
});

test('un membre « agent » consulte la carte sans bouton et reçoit 403 sur les envois', function () {
    config(['portail.settings.shipper_card.fee_xof' => 25000]);
    $this->actingAs(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());

    $this->get(CARD_URL)->assertOk()->assertDontSee('Demander la carte')->assertSee('Avec votre rôle, vous consultez la carte.');
    $this->post(CARD_URL.'/demande', ($this->form)())->assertForbidden();

    $card = cardAt(ShipperCardStatus::Expiring, $this->organization, ['requested_at' => now(), 'amount_xof' => 25000, 'expires_at' => ShipperCard::endOfDay('2027-02-15')]);
    $this->get(CARD_URL)->assertOk()->assertDontSee('Payer en ligne')->assertDontSee('Demander le renouvellement');
    $this->post(CARD_URL.'/paiement', ($this->form)())->assertForbidden();

    $card->forceFill(['requested_at' => null])->save();
    $this->post(CARD_URL.'/renouvellement', ($this->form)())->assertForbidden();
    expect($card->fresh()->hasOpenRequest())->toBeFalse();
});

test('une autre structure ne voit ni ne touche la carte', function () {
    config(['portail.settings.shipper_card.fee_xof' => 25000]);
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['number' => 'OIC-2027-0001', 'requested_at' => now(), 'amount_xof' => 25000]);
    app(GenerateShipperCardPdf::class)->handle($card);
    $payment = app(StartPayment::class)->handle($card, $this->owner, (string) Str::uuid());
    $payment = app(RecordPaymentEvent::class)->handle('fake', new PaymentEvent($payment->provider_reference, PaymentStatus::Paid, 25000));

    $other = Organization::factory()->verified()->create();
    $this->actingAs(User::factory()->inOrganization($other)->create());
    $form = ['organization' => $other->uuid, 'cle' => (string) Str::uuid()];

    $this->get(CARD_URL)->assertOk()->assertSee('Aucune carte')->assertDontSee('OIC-2027-0001')->assertDontSee('Société Ivoire Négoce');
    $this->post(CARD_URL.'/renouvellement', $form)->assertNotFound();
    $this->post(CARD_URL.'/paiement', $form)->assertNotFound();
    $this->post(CARD_URL.'/renouvellement', ['organization' => $this->organization->uuid, 'cle' => (string) Str::uuid()])->assertSessionHas('error');
    $this->get(URL::temporarySignedRoute('app.card.pdf', now()->addMinutes(5)))->assertNotFound();
    $this->get(URL::temporarySignedRoute('app.card.receipt', now()->addMinutes(5), ['payment' => $payment]))->assertNotFound();
    expect($card->fresh()->requested_at)->not->toBeNull();
});

test('vérification publique d’une carte valable : seules les données publiques', function (string $prefix, string $verdict, string $state) {
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['number' => 'OIC-2027-0001', 'expires_at' => ShipperCard::endOfDay('2027-12-31'), 'amount_xof' => 31000]);
    auth()->logout();

    $response = $this->get("http://localhost{$prefix}/verifier/carte/{$card->qr_token}")->assertOk()->assertDontSee('portail.')
        ->assertSee('<h1>'.$verdict.'</h1>', false)->assertSee($state)
        ->assertSeeInOrder(['OIC-2027-0001', 'Société Ivoire Négoce', '2027'])
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('Referrer-Policy', 'same-origin');
    foreach (['NCC-SECRET-42', 'Awa Titulaire', $this->owner->email, '31 000', '31,000'] as $private) {
        $response->assertDontSee($private);
    }
})->with([
    'français' => ['', 'Carte valable', 'La carte est en cours de validité.'],
    'anglais' => ['/en', 'Card valid', 'The card is currently valid.'],
]);

test('vérification publique : carte suspendue ou expirée non valable, sans motif', function (ShipperCardStatus $status, array $data, string $state) {
    $card = cardAt($status, $this->organization, ['suspension_reason' => 'Motif interne confidentiel', ...$data]);

    $this->get($card->verificationUrl())->assertOk()->assertSee('<h1>Carte non valable</h1>', false)->assertSee($state)
        ->assertDontSee('Motif interne confidentiel')->assertDontSee('NCC-SECRET-42');
})->with([
    'suspendue' => [ShipperCardStatus::Suspended, [], 'La carte est suspendue par l’OIC.'],
    'expirée' => [ShipperCardStatus::Expired, ['expires_at' => '2027-01-05 23:59:59'], 'La carte est échue.'],
    'échéance passée, statut pas encore à jour' => [ShipperCardStatus::Active, ['expires_at' => '2027-01-09 23:59:59'], 'L’échéance de la carte est passée.'],
]);

test('vérification publique : un jeton inconnu donne 404', function () {
    cardAt(ShipperCardStatus::Pending, $this->organization);

    $this->get('http://localhost/verifier/carte/inconnu')->assertNotFound()->assertSee('Carte inconnue')->assertSee('Soyez prudent')
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->get('http://localhost/en/verifier/carte/inconnu')->assertNotFound()->assertSee('Unknown card');
});

test('le PDF de la carte porte l’habillage de l’OIC et les mentions à fournir', function () {
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['number' => 'OIC-2027-0001'])->load('organization');

    expect(view('pdf.shipper-card', ['card' => $card])->render())
        ->toContain('Carte du chargeur')->toContain('N° OIC-2027-0001')->toContain('Société Ivoire Négoce')
        ->toContain('Mentions officielles de la carte : [à fournir]')->toContain('data:image/png;base64,')->toContain('data:image/svg+xml;base64,');

    app(GenerateShipperCardPdf::class)->handle($card);
    expect(Storage::disk('private')->get($card->fresh()->pdf_path))->toStartWith('%PDF');
});

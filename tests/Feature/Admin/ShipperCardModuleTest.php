<?php

use App\Actions\Payment\RecordPaymentEvent;
use App\Actions\Payment\StartPayment;
use App\Actions\ShipperCard\GenerateShipperCardPdf;
use App\Actions\ShipperCard\RequestShipperCard;
use App\Enums\PaymentStatus;
use App\Enums\ShipperCardStatus;
use App\Enums\StaffRole;
use App\Events\ShipperCardChanged;
use App\Jobs\ShipperCard\GenerateShipperCardPdfJob;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\ShipperCard;
use App\Models\User;
use App\Notifications\ShipperCard\ShipperCardToReview;
use App\Notifications\ShipperCard\ShipperCardUpdated;
use App\Services\Payment\PaymentEvent;
use App\Support\Admin\AdminModule;
use App\Support\Admin\QueueCounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Ivoire Négoce']);
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->officer = confirmedAgent(StaffRole::AccountOfficer);
});

/** Journal écrit par l'agent pour cette carte. */
function adminCardLogged(string $action, ShipperCard $card, User $by): bool
{
    return ActivityLog::query()->where('action', $action)->where('user_id', $by->id)->whereMorphedTo('subject', $card)->exists();
}

/** Paiement confirmé de la demande en cours. */
function adminCardPaid(ShipperCard $card, User $owner): void
{
    $payment = app(StartPayment::class)->handle($card, $owner, (string) Str::uuid());
    app(RecordPaymentEvent::class)->handle('fake', new PaymentEvent($payment->provider_reference, PaymentStatus::Paid, $payment->amount_xof));
}

test('la file sépare demandes, renouvellements et échéances, avec leurs compteurs et l’état du paiement', function () {
    $paidOrganization = Organization::factory()->verified()->create(['legal_name' => 'Structure Payée']);
    $paid = cardAt(ShipperCardStatus::Pending, $paidOrganization, ['amount_xof' => 15000, 'requested_at' => now()->subDay()]);
    adminCardPaid($paid, User::factory()->inOrganization($paidOrganization)->create());
    cardAt(ShipperCardStatus::Pending, Organization::factory()->verified()->create(['legal_name' => 'Structure À Payer']), ['amount_xof' => 15000, 'requested_at' => now()->subDays(3)]);
    cardAt(ShipperCardStatus::Pending, $this->organization, ['requested_at' => now()->subDays(9)]);
    cardAt(ShipperCardStatus::Expiring, Organization::factory()->verified()->create(['legal_name' => 'Structure Renouvelle']),
        ['number' => 'REN-001', 'requested_at' => now()->subDay(), 'expires_at' => '2027-02-01 23:59:59']);
    cardAt(ShipperCardStatus::Active, Organization::factory()->verified()->create(['legal_name' => 'Structure Active']), ['number' => 'ACT-001']);
    cardAt(ShipperCardStatus::Expired, Organization::factory()->verified()->create(['legal_name' => 'Structure Expirée']), ['number' => 'EXP-001', 'expires_at' => '2026-12-01 23:59:59']);
    cardAt(ShipperCardStatus::Suspended, Organization::factory()->verified()->create(['legal_name' => 'Structure Suspendue']), ['number' => 'SUS-001', 'suspension_reason' => 'Fraude']);
    $this->actingAs($this->officer);

    $response = $this->get(route('admin.cards.index'))->assertOk()
        ->assertSeeInOrder(['Ivoire Négoce', 'Structure À Payer', 'Structure Payée'])
        ->assertSee('Sans paiement en ligne')->assertSee('À payer')->assertSee('Payée')
        ->assertDontSee('Structure Renouvelle')->assertDontSee('Structure Active');
    foreach (['Demandes à traiter' => 3, 'Renouvellements demandés' => 1, 'Expirent sous 60 jours' => 1, 'Actives' => 1, 'Expirées' => 1, 'Suspendues' => 1] as $tab => $count) {
        $response->assertSeeHtml($tab.' <span class="badge badge-sm tabular-nums">'.$count.'</span>');
    }

    $this->get(route('admin.cards.index', ['statut' => 'renouvellements']))->assertSee('Structure Renouvelle')->assertSee('Renouvellement')->assertDontSee('Ivoire Négoce');
    $this->get(route('admin.cards.index', ['statut' => 'expirent']))->assertSee('REN-001')->assertSee('22 jours restants');
    $this->get(route('admin.cards.index', ['statut' => 'actives']))->assertSee('ACT-001')->assertDontSee('REN-001');
    $this->get(route('admin.cards.index', ['statut' => 'expirees']))->assertSee('EXP-001')->assertSee('Échue depuis 40 jours');
    $this->get(route('admin.cards.index', ['statut' => 'suspendues']))->assertSee('SUS-001');
    $this->get(route('admin.cards.index', ['statut' => 'actives', 'q' => 'act-0']))->assertSee('ACT-001');
    $this->get(route('admin.cards.index', ['q' => 'payer']))->assertSee('Structure À Payer')->assertDontSee('Ivoire Négoce');

    // Badge du menu et tableau de bord : premières demandes et renouvellements.
    Cache::forget(QueueCounts::CACHE_KEY);
    expect(app(QueueCounts::class)->for(AdminModule::Cards))->toBe(4);
    $this->get(route('admin.dashboard'))->assertOk()->assertSee('Cartes à traiter')
        ->assertSeeHtml('href="'.route('admin.cards.index').'"')->assertSeeHtml('data-queue="cards"');
});

test('l’agent émet une carte demandée : numéro, échéance, QR code, historique, journal et notification', function () {
    Queue::fake([GenerateShipperCardPdfJob::class]);
    $card = cardAt(ShipperCardStatus::Pending, $this->organization);
    $this->actingAs($this->officer);

    $this->get(route('admin.cards.show', $card))->assertOk()->assertSee('Ivoire Négoce')->assertSee('Émettre la carte')
        ->assertSee('Format [à fournir]')->assertSee('Durée de validité [à fournir]')
        ->assertSeeHtml('min="2027-01-11"')->assertSeeHtml('href="'.route('admin.organizations.show', $this->organization).'"');

    $this->post(route('admin.cards.issue', $card), ['_action' => 'issue', 'number' => ' CC-2027  001 ', 'expires_on' => '2028-01-09'])
        ->assertRedirect(route('admin.cards.show', $card))->assertSessionHas('success', fn (string $message) => str_contains($message, 'CC-2027 001'));

    $card->refresh();
    expect($card)->status->toBe(ShipperCardStatus::Active)->number->toBe('CC-2027 001')->qr_token->not->toBeNull()->requested_at->toBeNull()
        ->and($card->expires_at->tz('Africa/Abidjan')->toDateString())->toBe('2028-01-09')
        ->and($card->statusHistories()->sole())->from->toBe('pending')->to->toBe('active')->user_id->toBe($this->officer->id)
        ->and(adminCardLogged('shipper_card.issued', $card, $this->officer))->toBeTrue();
    Notification::assertSentTo($this->owner, ShipperCardUpdated::class, fn ($notification) => $notification->change === ShipperCardChanged::ISSUED);
    Queue::assertPushed(GenerateShipperCardPdfJob::class);

    $this->get(route('admin.cards.show', $card))->assertOk()->assertSee('Carte n° CC-2027 001')->assertSee('Carte émise')
        ->assertSee('QR code de vérification')->assertSeeHtml('href="'.$card->verificationUrl().'"')->assertSee('Renouveler la carte');
});

test('l’émission signale le numéro manquant ou déjà pris, et l’échéance trop proche', function () {
    cardAt(ShipperCardStatus::Active, Organization::factory()->verified()->create(), ['number' => 'PRIS-1']);
    $card = cardAt(ShipperCardStatus::Pending, $this->organization);
    $this->actingAs($this->officer)->from(route('admin.cards.show', $card));

    $this->post(route('admin.cards.issue', $card), ['_action' => 'issue', 'number' => '', 'expires_on' => '2028-01-09'])
        ->assertRedirect(route('admin.cards.show', $card))->assertSessionHasErrors(['number' => 'Saisissez le numéro attribué à la carte.']);
    $this->post(route('admin.cards.issue', $card), ['_action' => 'issue', 'number' => 'PRIS-1', 'expires_on' => '2028-01-09'])
        ->assertSessionHasErrors(['number' => 'Ce numéro est déjà attribué à une autre carte.']);
    $this->post(route('admin.cards.issue', $card), ['_action' => 'issue', 'number' => 'NEUF-1', 'expires_on' => '2027-01-10'])
        ->assertSessionHasErrors(['expires_on' => 'L’échéance doit tomber le 11/01/2027 ou après.']);
    $this->post(route('admin.cards.issue', $card), ['_action' => 'issue', 'number' => 'NEUF-1', 'expires_on' => ''])
        ->assertSessionHasErrors('expires_on');

    expect($card->fresh()->status)->toBe(ShipperCardStatus::Pending);

    // La modale se rouvre avec son message.
    $this->post(route('admin.cards.issue', $card), ['_action' => 'issue', 'number' => '', 'expires_on' => '2028-01-09']);
    $this->get(route('admin.cards.show', $card))->assertSeeHtml('data-dialog-auto')->assertSee('Saisissez le numéro attribué à la carte.');
});

test('durée de validité connue : l’échéance est préremplie et peut être laissée telle quelle', function () {
    Queue::fake([GenerateShipperCardPdfJob::class]);
    config(['portail.settings.shipper_card.validity_months' => 12]);
    $card = cardAt(ShipperCardStatus::Pending, $this->organization);
    $this->actingAs($this->officer);

    $this->get(route('admin.cards.show', $card))->assertSeeHtml('value="2028-01-10"')->assertSee('durée de validité de 12 mois');
    $this->post(route('admin.cards.issue', $card), ['_action' => 'issue', 'number' => 'C-12', 'expires_on' => ''])->assertSessionHas('success');

    expect($card->fresh()->expires_at->tz('Africa/Abidjan')->toDateString())->toBe('2028-01-10');
});

test('une demande payante non payée est refusée en message, sans bouton d’émission', function () {
    $card = cardAt(ShipperCardStatus::Pending, $this->organization, ['amount_xof' => 15000]);
    $this->actingAs($this->officer);

    $this->get(route('admin.cards.show', $card))->assertOk()->assertSee('Paiement attendu')->assertDontSee('Émettre la carte');
    $this->post(route('admin.cards.issue', $card), ['_action' => 'issue', 'number' => 'C-1', 'expires_on' => '2028-01-09'])
        ->assertRedirect(route('admin.cards.show', $card))->assertSessionHas('error', __('domain.shipper_card_payment_required'));

    expect($card->fresh())->status->toBe(ShipperCardStatus::Pending)->number->toBeNull();
});

test('l’agent renouvelle une carte, avec ou sans demande, après l’échéance en cours', function () {
    Queue::fake([GenerateShipperCardPdfJob::class]);
    $card = cardAt(ShipperCardStatus::Expiring, $this->organization, ['number' => 'C-77', 'expires_at' => '2027-02-15 23:59:59', 'requested_at' => now()]);
    $this->actingAs($this->officer)->from(route('admin.cards.show', $card));

    $this->get(route('admin.cards.show', $card))->assertSee('Renouvellement demandé')->assertSeeHtml('min="2027-02-16"');
    $this->post(route('admin.cards.renew', $card), ['_action' => 'renew', 'expires_on' => '2027-02-15'])
        ->assertSessionHasErrors(['expires_on' => 'L’échéance doit tomber le 16/02/2027 ou après.']);

    $this->post(route('admin.cards.renew', $card), ['_action' => 'renew', 'expires_on' => '2028-02-15'])
        ->assertRedirect(route('admin.cards.show', $card))->assertSessionHas('success');

    $card->refresh();
    expect($card)->status->toBe(ShipperCardStatus::Active)->number->toBe('C-77')->requested_at->toBeNull()
        ->and($card->expires_at->tz('Africa/Abidjan')->toDateString())->toBe('2028-02-15')
        ->and($card->statusHistories()->latest('id')->first())->from->toBe('expiring')->to->toBe('active')
        ->and(adminCardLogged('shipper_card.renewed', $card, $this->officer))->toBeTrue();
    Notification::assertSentTo($this->owner, ShipperCardUpdated::class, fn ($notification) => $notification->change === ShipperCardChanged::RENEWED);

    // Sans demande du chargeur (règlement au guichet).
    $expired = cardAt(ShipperCardStatus::Expired, Organization::factory()->verified()->create(), ['expires_at' => '2026-12-31 23:59:59']);
    $this->get(route('admin.cards.show', $expired))->assertSee('Aucune demande de la structure');
    $this->post(route('admin.cards.renew', $expired), ['_action' => 'renew', 'expires_on' => '2028-01-31'])->assertSessionHas('success');
    expect($expired->fresh()->status)->toBe(ShipperCardStatus::Active);
});

test('l’agent suspend une carte avec un motif lu par le chargeur, puis la réactive', function () {
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['number' => 'C-9']);
    $this->actingAs($this->officer)->from(route('admin.cards.show', $card));

    $this->get(route('admin.cards.show', $card))->assertSee('Suspendre la carte')->assertSee('lu par le chargeur')->assertSeeHtml('maxlength="500"');
    $this->post(route('admin.cards.suspend', $card), ['_action' => 'suspend', 'reason' => '  '])
        ->assertSessionHasErrors(['reason' => 'Saisissez le motif de la suspension : le chargeur le lira.']);
    $this->post(route('admin.cards.suspend', $card), ['_action' => 'suspend', 'reason' => str_repeat('a', 501)])->assertSessionHasErrors('reason');
    expect($card->fresh()->status)->toBe(ShipperCardStatus::Active);

    $this->post(route('admin.cards.suspend', $card), ['_action' => 'suspend', 'reason' => 'Pièces de la structure à mettre à jour.'])
        ->assertRedirect(route('admin.cards.show', $card))->assertSessionHas('success');

    $card->refresh();
    expect($card)->status->toBe(ShipperCardStatus::Suspended)->suspension_reason->toBe('Pièces de la structure à mettre à jour.')
        ->and($card->statusHistories()->latest('id')->first())->to->toBe('suspended')->comment->toBe('Pièces de la structure à mettre à jour.')
        ->and(ActivityLog::query()->where('action', 'shipper_card.suspended')->sole()->changes)->not->toContain('Pièces de la structure à mettre à jour.');
    Notification::assertSentTo($this->owner, ShipperCardUpdated::class, fn ($notification) => $notification->change === ShipperCardChanged::SUSPENDED
        && $notification->reason === 'Pièces de la structure à mettre à jour.');

    $this->get(route('admin.cards.show', $card))->assertSee('Motif communiqué au chargeur : Pièces de la structure à mettre à jour.')
        ->assertSee('Réactiver la carte')->assertDontSee('Renouveler la carte')->assertDontSee('Télécharger le PDF');

    $this->post(route('admin.cards.reactivate', $card))->assertRedirect(route('admin.cards.show', $card))->assertSessionHas('success');
    expect($card->fresh())->status->toBe(ShipperCardStatus::Active)->suspension_reason->toBeNull()
        ->and(adminCardLogged('shipper_card.reactivated', $card, $this->officer))->toBeTrue();
    Notification::assertSentTo($this->owner, ShipperCardUpdated::class, fn ($notification) => $notification->change === ShipperCardChanged::REACTIVATED);
});

test('une transition impossible revient avec un message clair', function () {
    $card = cardAt(ShipperCardStatus::Pending, $this->organization);
    $this->actingAs($this->officer);

    $this->post(route('admin.cards.reactivate', $card))
        ->assertRedirect(route('admin.cards.show', $card))->assertSessionHas('error', fn (string $message) => str_contains($message, 'En attente'));
    $this->post(route('admin.cards.pdf.regenerate', $card))->assertSessionHas('error', __('domain.shipper_card_no_document'));
    $this->get(route('admin.cards.pdf', $card))->assertNotFound();
});

test('l’agent refait et télécharge le PDF d’une carte en cours de validité', function () {
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['number' => 'CC 42']);
    $this->actingAs($this->officer);

    $this->get(route('admin.cards.pdf', $card))->assertRedirect(route('admin.cards.show', $card))->assertSessionHas('error', __('domain.shipper_card_pdf_pending'));

    Queue::fake([GenerateShipperCardPdfJob::class]);
    $this->post(route('admin.cards.pdf.regenerate', $card))->assertRedirect(route('admin.cards.show', $card))->assertSessionHas('success');
    Queue::assertPushed(GenerateShipperCardPdfJob::class, fn (GenerateShipperCardPdfJob $job) => $job->force && $job->card->is($card));
    expect(adminCardLogged('shipper_card.pdf_regenerated', $card, $this->officer))->toBeTrue();

    app(GenerateShipperCardPdf::class)->handle($card);
    $this->get(route('admin.cards.show', $card))->assertSee('Télécharger le PDF');
    $this->get(route('admin.cards.pdf', $card))->assertOk()->assertDownload('carte-chargeur-cc-42.pdf');
});

test('l’e-mail aux agents mène à la fiche de la carte', function () {
    $card = app(RequestShipperCard::class)->handle($this->organization, $this->owner);

    Notification::assertSentTo($this->officer, ShipperCardToReview::class, function (ShipperCardToReview $notification) {
        expect($notification->toMail($this->officer)->actionUrl)->toBe(route('admin.cards.show', $notification->card));

        return true;
    });
    expect($card->status)->toBe(ShipperCardStatus::Pending);
});

/**
 * Toutes les routes du module.
 *
 * @return array<string, array{0: string, 1: string}> nom => [méthode, adresse]
 */
function adminCardRoutes(ShipperCard $card): array
{
    return [
        'index' => ['get', route('admin.cards.index')],
        'show' => ['get', route('admin.cards.show', $card)],
        'pdf' => ['get', route('admin.cards.pdf', $card)],
        'regenerate' => ['post', route('admin.cards.pdf.regenerate', $card)],
        'issue' => ['post', route('admin.cards.issue', $card)],
        'renew' => ['post', route('admin.cards.renew', $card)],
        'suspend' => ['post', route('admin.cards.suspend', $card)],
        'reactivate' => ['post', route('admin.cards.reactivate', $card)],
        'refuse' => ['post', route('admin.cards.refuse', $card)],
        'close-renewal' => ['post', route('admin.cards.close-renewal', $card)],
        'counter' => ['post', route('admin.cards.counter')],
    ];
}

test('un éditeur, un agent de la formation ou un agent BSC reçoit un refus sur chaque route, un invité va à la connexion', function () {
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['number' => 'C-1']);
    $routes = adminCardRoutes($card);
    $data = ['number' => 'PIRATE', 'expires_on' => '2030-01-01', 'reason' => 'Pirate', 'organization' => $this->organization->uuid];

    foreach ($routes as [$method, $url]) {
        $this->{$method}($url, $data)->assertRedirect(route('admin.login'));
    }

    foreach ([StaffRole::Editor, StaffRole::TrainingOfficer, StaffRole::BscOfficer] as $role) {
        $this->actingAs(confirmedAgent($role));

        foreach ($routes as $name => [$method, $url]) {
            expect($this->{$method}($url, $data)->status())->toBe(403, $role->value.' '.$name);
        }
    }

    expect($card->fresh())->status->toBe(ShipperCardStatus::Active)->number->toBe('C-1')
        ->and($card->statusHistories()->count())->toBe(0);
});

test('le super administrateur ouvre le module', function () {
    $card = cardAt(ShipperCardStatus::Pending, $this->organization);

    $this->actingAs(confirmedAgent(StaffRole::SuperAdmin))->get(route('admin.cards.show', $card))->assertOk()->assertSee('Émettre la carte');
});

test('l’agent refuse une première demande avec un motif lu par le chargeur', function () {
    $card = cardAt(ShipperCardStatus::Pending, $this->organization);
    $this->actingAs($this->officer)->from(route('admin.cards.show', $card));

    $this->get(route('admin.cards.show', $card))->assertSee('Refuser la demande');
    $this->post(route('admin.cards.refuse', $card), ['_action' => 'refuse', 'reason' => ''])
        ->assertSessionHasErrors(['reason' => 'Saisissez le motif : le chargeur le lira.']);
    expect($card->fresh()->status)->toBe(ShipperCardStatus::Pending);

    $this->post(route('admin.cards.refuse', $card), ['_action' => 'refuse', 'reason' => 'Pièces illisibles'])
        ->assertRedirect(route('admin.cards.show', $card))->assertSessionHas('success');

    expect($card->fresh())->status->toBe(ShipperCardStatus::Refused)->refusal_reason->toBe('Pièces illisibles')->requested_at->toBeNull()
        ->and($card->statusHistories()->where('to', 'refused')->where('comment', 'Pièces illisibles')->exists())->toBeTrue();
    Notification::assertSentTo($this->owner, ShipperCardUpdated::class, fn ($notification) => $notification->change === ShipperCardChanged::REFUSED);

    $this->get(route('admin.cards.show', $card))->assertSee('Motif communiqué au chargeur : Pièces illisibles')->assertSee('Créer une carte au guichet');
    $this->get(route('admin.cards.index', ['statut' => 'refusees']))->assertSee('Ivoire Négoce')
        ->assertSeeHtml('Refusées <span class="badge badge-sm tabular-nums">1</span>');
});

test('une demande payée ne se refuse pas : bouton masqué, refus en message', function () {
    $card = cardAt(ShipperCardStatus::Pending, $this->organization, ['amount_xof' => 15000]);
    adminCardPaid($card, $this->owner);
    $this->actingAs($this->officer)->from(route('admin.cards.show', $card));

    $this->get(route('admin.cards.show', $card))->assertDontSee('Refuser la demande');
    $this->post(route('admin.cards.refuse', $card), ['reason' => 'Trop tard'])->assertSessionHas('error', __('domain.payment_already_paid'));
    expect($card->fresh()->status)->toBe(ShipperCardStatus::Pending);
});

test('l’agent clôt un renouvellement demandé non payé, sans changer la carte', function () {
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['number' => 'C-9', 'requested_at' => now()->subDay()]);
    $expiry = $card->expires_at;
    $this->actingAs($this->officer)->from(route('admin.cards.show', $card));

    $this->get(route('admin.cards.show', $card))->assertSee('Clore le renouvellement');
    $this->post(route('admin.cards.close-renewal', $card), ['_action' => 'close-renewal', 'reason' => ''])->assertSessionHasErrors('reason');
    $this->post(route('admin.cards.close-renewal', $card), ['_action' => 'close-renewal', 'reason' => 'Demande en double'])->assertSessionHas('success');

    expect($card->fresh())->status->toBe(ShipperCardStatus::Active)->requested_at->toBeNull()->refusal_reason->toBe('Demande en double')
        ->and($card->fresh()->expires_at->equalTo($expiry))->toBeTrue()
        ->and(adminCardLogged('shipper_card.renewal_closed', $card, $this->officer))->toBeTrue();
    Notification::assertSentTo($this->owner, ShipperCardUpdated::class, fn ($notification) => $notification->change === ShipperCardChanged::RENEWAL_CLOSED);

    $this->get(route('admin.cards.show', $card))->assertSee('Dernier renouvellement demandé clos')->assertSee('Renouvellement demandé clos')->assertDontSee('Clore le renouvellement');
    $this->post(route('admin.cards.close-renewal', $card), ['reason' => 'Encore'])->assertSessionHas('error', __('domain.shipper_card_no_open_request'));
});

test('l’agent crée une carte au guichet depuis la file ou la fiche de la structure', function () {
    Queue::fake([GenerateShipperCardPdfJob::class]);
    $pending = Organization::factory()->create(['legal_name' => 'Structure Non Vérifiée']);
    $withCard = Organization::factory()->verified()->create(['legal_name' => 'Structure Équipée']);
    cardAt(ShipperCardStatus::Active, $withCard);
    $this->actingAs($this->officer)->from(route('admin.cards.index'));

    $this->get(route('admin.cards.index'))->assertSee('Créer une carte au guichet')->assertSeeHtml('value="'.$this->organization->uuid.'"')
        ->assertDontSeeHtml('value="'.$pending->uuid.'"')->assertDontSeeHtml('value="'.$withCard->uuid.'"');

    $this->post(route('admin.cards.counter'), ['_action' => 'counter', 'organization' => $this->organization->uuid, 'number' => '', 'expires_on' => ''])
        ->assertSessionHasErrors(['number', 'expires_on']);
    $this->post(route('admin.cards.counter'), ['_action' => 'counter', 'organization' => $pending->uuid, 'number' => 'G-0', 'expires_on' => '2028-01-09'])
        ->assertSessionHas('error', __('domain.shipper_card_organization_not_verified'));
    $this->post(route('admin.cards.counter'), ['_action' => 'counter', 'organization' => $withCard->uuid, 'number' => 'G-0', 'expires_on' => '2029-01-09'])
        ->assertSessionHas('error', __('domain.shipper_card_already_exists'));

    $this->post(route('admin.cards.counter'), ['_action' => 'counter', 'organization' => $this->organization->uuid, 'number' => 'G-001', 'expires_on' => '2028-01-09'])
        ->assertSessionHas('success');

    $card = $this->organization->shipperCards()->sole();
    expect($card)->status->toBe(ShipperCardStatus::Active)->number->toBe('G-001')->amount_xof->toBeNull()->qr_token->not->toBeNull()
        ->and(ActivityLog::query()->where('action', 'shipper_card.issued')->whereMorphedTo('subject', $card)->value('changes'))->toMatchArray(['via' => 'counter']);
    Notification::assertSentTo($this->owner, ShipperCardUpdated::class, fn ($notification) => $notification->change === ShipperCardChanged::ISSUED);
    $this->get(route('admin.cards.show', $card))->assertSee('Émise au guichet, sans demande en ligne');

    $other = Organization::factory()->verified()->create(['legal_name' => 'Structure Au Guichet']);
    $this->get(route('admin.organizations.show', $other))->assertOk()->assertSee('Aucune carte pour cette structure.')->assertSee('Créer une carte au guichet')
        ->assertSeeHtml('name="organization" value="'.$other->uuid.'"');
    $this->get(route('admin.organizations.show', $this->organization))->assertSee('N° G-001')->assertDontSee('Créer une carte au guichet');
});

test('la recherche globale trouve une carte émise par son numéro', function () {
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['number' => 'OIC-2027-0042']);
    cardAt(ShipperCardStatus::Pending, Organization::factory()->verified()->create());

    $this->actingAs($this->officer)->get(route('admin.search', ['q' => '2027-0042']))->assertOk()
        ->assertSee('OIC-2027-0042')->assertSeeHtml('href="'.route('admin.cards.show', $card).'"')->assertSee('Ivoire Négoce');

    $this->actingAs(confirmedAgent(StaffRole::BscOfficer))->get(route('admin.search', ['q' => '2027-0042']))->assertDontSee('OIC-2027-0042');
});

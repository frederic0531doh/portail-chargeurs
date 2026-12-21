<?php

use App\Enums\FreightCapacityStatus;
use App\Enums\FreightOfferStatus;
use App\Enums\FreightProposalStatus;
use App\Enums\OrganizationRole;
use App\Enums\TruckType;
use App\Models\FreightCapacity;
use App\Models\FreightOffer;
use App\Models\FreightProposal;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const FREIGHT_URL = 'http://localhost/espace/fret';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-19 10:42:00');
    Notification::fake();
    Queue::fake();
    $this->seed(CatalogSeeder::class);

    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Société Démo SA', 'phone' => '+225 27 20 00 00 01', 'email' => 'fret@demo.test']);
    $this->user = User::factory()->inOrganization($this->organization)->create();
    $this->carrier = Organization::factory()->verified()->carrier()->create(['legal_name' => 'Transports Kouassi', 'phone' => '+225 07 00 00 00 02', 'email' => 'contact@kouassi.test']);
    $this->carrierUser = User::factory()->inOrganization($this->carrier)->create();
    $this->actingAs($this->user);

    /** Offre ouverte d'une structure (la structure active par défaut). */
    $this->offer = fn (array $data = [], ?Organization $organization = null) => FreightOffer::factory()->open()
        ->for($organization ?? $this->organization)->create(['origin' => 'Abidjan', 'destination' => 'Bouaké', 'goods_type' => 'Conteneur 40’', ...$data]);

    /** Saisie complète de l'encadré « Publier ». */
    $this->input = fn (array $data = []) => [
        'organization' => $this->organization->uuid, 'cle' => (string) Str::uuid(), 'suite' => 'publier',
        'origin' => ' San Pedro ', 'destination' => 'Man', 'goods_type' => 'Ciment en sacs', 'weight_t' => '28,5',
        'pickup_date' => '2026-12-22', 'truck_type' => 'flatbed', ...$data,
    ];
});

test('la place de marché liste les offres ouvertes des structures vérifiées', function () {
    $market = ($this->offer)(['origin' => 'San Pedro', 'destination' => 'Man', 'weight_t' => 28], $this->carrier);
    FreightProposal::factory()->for($market, 'offer')->count(2)->create();
    ($this->offer)(['reference' => 'FRET-2026-09977']);
    FreightOffer::factory()->for($this->carrier)->create(['reference' => 'FRET-2026-09001']); // brouillon
    ($this->offer)(['reference' => 'FRET-2026-09002'], Organization::factory()->create()); // structure non vérifiée

    $this->get(FREIGHT_URL)->assertOk()
        ->assertSee('Bourse de Fret électronique')->assertSee('Offres de fret')->assertSee('2 résultats')
        ->assertSee('San Pedro → Man')->assertSee('Chargeur vérifié')->assertSee('2 propositions')->assertSee('28'."\u{00A0}".'t')->assertSee('Départ 26 déc.')
        ->assertSee('Votre offre')->assertSee(FREIGHT_URL.'/offres/'.$market->uuid.'"', false)
        ->assertSee('Une nouvelle offre de fret')->assertSee('Publier l’offre')
        ->assertDontSee('FRET-2026-09001')->assertDontSee('FRET-2026-09002')->assertDontSee('Données d’exemple')->assertDontSee('portail.');

    $this->get('http://localhost/en/espace/fret')->assertOk()->assertSee('Electronic Freight Exchange')->assertSee('2 results')
        ->assertSee('Verified shipper')->assertDontSee('portail.');
});

test('les filtres réduisent la liste et une valeur invalide est ignorée', function () {
    ($this->offer)(['origin' => 'San Pedro', 'destination' => 'Man'], $this->carrier);
    ($this->offer)(['origin' => 'Abidjan', 'destination' => 'Bamako'], $this->carrier);

    $this->get(FREIGHT_URL.'?origine=San+Pedro')->assertOk()->assertSee('1 résultat')->assertSee('San Pedro → Man')->assertDontSee('Abidjan → Bamako')
        ->assertSee('<option value="San Pedro" selected>', false)->assertSee('Effacer les filtres');
    $this->get(FREIGHT_URL.'?origine=Korhogo')->assertOk()->assertSee('Aucune offre ne correspond à ces filtres.');
    $this->get(FREIGHT_URL.'?date=pas-une-date&origine[]=x')->assertOk()->assertSee('2 résultats');
});

test('le titulaire publie une offre depuis l’encadré, en un envoi', function () {
    $input = ($this->input)();

    $this->post(FREIGHT_URL.'/offres/nouvelle', $input)->assertRedirect(FREIGHT_URL.'/offres/'.($offer = FreightOffer::sole())->uuid)
        ->assertSessionHas('success', 'Offre publiée sur la place de marché.');
    expect($offer)->status->toBe(FreightOfferStatus::Open)->origin->toBe('San Pedro')->weight_t->toBe('28.50')
        ->organization_id->toBe($this->organization->id)->client_uuid->toBe($input['cle'])
        ->and($offer->closing_at->toIso8601String())->toBe('2026-12-22T23:59:59+00:00');

    // Même formulaire renvoyé (double clic) : aucune nouvelle offre.
    $this->post(FREIGHT_URL.'/offres/nouvelle', $input)->assertRedirect(FREIGHT_URL.'/offres/'.$offer->uuid);
    expect(FreightOffer::count())->toBe(1);

    $this->get(FREIGHT_URL.'/offres/'.$offer->uuid)->assertOk()->assertSee($offer->reference)->assertSee('Votre offre est sur la place de marché.')
        ->assertSee('Propositions reçues (0)')->assertSee('Aucune proposition pour le moment.')->assertSee('Annuler l’offre')
        ->assertDontSee('Envoyer la proposition')->assertDontSee('portail.');
});

test('la publication refuse une saisie incomplète sans rien créer', function () {
    $this->from(FREIGHT_URL)->post(FREIGHT_URL.'/offres/nouvelle', ($this->input)(['goods_type' => '', 'weight_t' => 'beaucoup']))
        ->assertRedirect(FREIGHT_URL)->assertSessionHasErrors(['goods_type', 'weight_t' => 'Saisissez un tonnage en tonnes, par exemple 28 ou 28,5.']);
    $this->from(FREIGHT_URL)->post(FREIGHT_URL.'/offres/nouvelle', ($this->input)(['pickup_date' => '2026-12-18']))->assertSessionHasErrors('pickup_date');
    expect(FreightOffer::count())->toBe(0);

    $this->from(FREIGHT_URL)->followingRedirects()->post(FREIGHT_URL.'/offres/nouvelle', ($this->input)(['goods_type' => '']))
        ->assertSee('id="pm-erreur"', false)->assertSee('value="San Pedro"', false);
});

test('un agent enregistre un brouillon que le titulaire publie', function () {
    $agent = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    $this->actingAs($agent);

    $this->get(FREIGHT_URL)->assertSee('Enregistrer le brouillon')->assertDontSee('Publier l’offre')
        ->assertSee('Seuls le titulaire et les gestionnaires de la structure publient une offre');
    $this->post(FREIGHT_URL.'/offres/nouvelle', ($this->input)(['suite' => 'brouillon', 'goods_type' => '']))
        ->assertRedirect(FREIGHT_URL.'/offres/'.($offer = FreightOffer::sole())->uuid.'/modification')->assertSessionHas('success');
    expect($offer->status)->toBe(FreightOfferStatus::Draft);

    $page = FREIGHT_URL.'/offres/'.$offer->uuid;
    $this->get($page)->assertOk()->assertSee('Cette offre est un brouillon.')->assertSee("À compléter avant la publication\u{00A0}: Marchandise.")
        ->assertDontSee($page.'/publication"', false);
    $this->post($page.'/publication')->assertForbidden();

    $this->actingAs($this->user);
    $this->put($page.'/modification', ['origin' => 'San Pedro', 'destination' => 'Man', 'goods_type' => 'Ciment', 'weight_t' => '28', 'truck_type' => 'flatbed', 'pickup_date' => '2026-12-22', 'suite' => 'publier'])
        ->assertRedirect($page)->assertSessionHas('success', 'Offre publiée sur la place de marché.');
    expect($offer->fresh()->status)->toBe(FreightOfferStatus::Open);
    $this->get($page.'/modification')->assertRedirect($page);
});

test('parcours : proposition du transporteur, acceptation par le chargeur', function () {
    $offer = ($this->offer)();
    $other = FreightProposal::factory()->for($offer, 'offer')->create();
    $page = FREIGHT_URL.'/offres/'.$offer->uuid;

    $this->actingAs($this->carrierUser);
    $this->get(FREIGHT_URL)->assertSee('Proposer un camion');
    $this->get($page)->assertOk()->assertSee('Offre ouverte aux propositions des transporteurs.')->assertSee('Société Démo SA')
        ->assertSee('fret@demo.test')->assertSee('Envoyer la proposition')->assertDontSee('Propositions reçues (')->assertDontSee('portail.');
    $this->post($page.'/propositions', ['organization' => $this->carrier->uuid, 'price_xof' => '1 250 000', 'trucks_count' => '2', 'message' => ' Départ possible demain. '])
        ->assertRedirect($page.'#propositions')->assertSessionHas('success', 'Proposition envoyée au chargeur.');
    $proposal = FreightProposal::query()->whereBelongsTo($this->carrier)->sole();
    expect($proposal)->price_xof->toBe(1250000)->trucks_count->toBe(2)->message->toBe('Départ possible demain.')->status->toBe(FreightProposalStatus::Pending);
    $this->get($page)->assertSee('Votre proposition')->assertSee('1'."\u{00A0}".'250'."\u{00A0}".'000'."\u{00A0}".'FCFA')
        ->assertSee('Votre structure a déjà une proposition en attente sur cette offre.')->assertSee('Retirer ma proposition')->assertDontSee('Envoyer la proposition');
    $this->get(FREIGHT_URL)->assertSee('Proposition envoyée');

    $this->actingAs($this->user);
    $this->get($page)->assertSee('Propositions reçues (2)')->assertSee('Transports Kouassi')->assertSee('contact@kouassi.test')
        ->assertSee($page.'/propositions/'.$proposal->uuid.'/acceptation"', false)->assertSee($page.'/propositions/'.$proposal->uuid.'/refus"', false)
        ->assertDontSee($page.'/propositions/'.$proposal->uuid.'/retrait"', false);
    $this->get(FREIGHT_URL.'?onglet=publications')->assertSee('2 propositions')->assertSee('Comparer');

    $this->post($page.'/propositions/'.$proposal->uuid.'/acceptation')->assertRedirect($page.'#propositions')->assertSessionHas('success');
    expect($offer->fresh())->status->toBe(FreightOfferStatus::Awarded)->awarded_proposal_id->toBe($proposal->id)
        ->and($other->fresh()->status)->toBe(FreightProposalStatus::Rejected);
    $this->get($page)->assertSee('Offre attribuée')->assertSee('Clôturer l’offre')->assertDontSee('/acceptation"', false);

    $this->post($page.'/cloture')->assertRedirect($page);
    expect($offer->fresh()->status)->toBe(FreightOfferStatus::Closed);

    // Le transporteur garde l'accès à l'offre et à sa proposition acceptée.
    $this->actingAs($this->carrierUser)->get($page)->assertOk()->assertSee('Acceptée');
    $this->get(FREIGHT_URL.'?onglet=publications')->assertSee('Mes propositions (1)')->assertSee('Votre proposition sur l’offre '.$offer->reference);
});

test('le transporteur retire sa proposition et le chargeur en refuse une autre', function () {
    $offer = ($this->offer)();
    $page = FREIGHT_URL.'/offres/'.$offer->uuid;
    $mine = FreightProposal::factory()->for($offer, 'offer')->for($this->carrier)->create();
    $other = FreightProposal::factory()->for($offer, 'offer')->create();

    $this->actingAs($this->carrierUser)->post($page.'/propositions/'.$mine->uuid.'/retrait')->assertRedirect($page.'#propositions');
    expect($mine->fresh()->status)->toBe(FreightProposalStatus::Withdrawn);
    // La proposition d'un autre transporteur n'existe pas pour lui.
    $this->post($page.'/propositions/'.$other->uuid.'/retrait')->assertNotFound();

    $this->actingAs($this->user)->post($page.'/propositions/'.$other->uuid.'/refus')->assertRedirect($page.'#propositions');
    expect($other->fresh()->status)->toBe(FreightProposalStatus::Rejected)->and($offer->fresh()->status)->toBe(FreightOfferStatus::Open);

    // Une transition impossible revient avec un message.
    $this->from($page)->post($page.'/propositions/'.$other->uuid.'/acceptation')->assertRedirect($page)->assertSessionHas('error');
});

test('une structure qui n’est pas transporteur ne propose pas de camion', function () {
    $offer = ($this->offer)([], $this->carrier);
    $page = FREIGHT_URL.'/offres/'.$offer->uuid;

    $this->get(FREIGHT_URL)->assertSee('Voir le détail')->assertDontSee('Proposer un camion');
    $this->get($page)->assertOk()->assertSee('Seules les structures de transporteur vérifiées par l’OIC proposent des camions')
        ->assertDontSee('Envoyer la proposition');
    $this->post($page.'/propositions', ['organization' => $this->organization->uuid, 'price_xof' => '100'])->assertForbidden();
    expect(FreightProposal::count())->toBe(0);
});

test('les coordonnées restent masquées tant que la structure active n’est pas vérifiée', function () {
    $pending = Organization::factory()->create();
    $this->actingAs(User::factory()->inOrganization($pending)->create());
    $offer = ($this->offer)();
    FreightCapacity::factory()->for($this->carrier)->create(['origin' => 'Bouaké', 'destination' => 'Abidjan']);

    $this->get(FREIGHT_URL)->assertOk()->assertSee('Abidjan → Bouaké')->assertSee('La publication et les coordonnées des autres structures ouvriront');
    $this->get(FREIGHT_URL.'/offres/'.$offer->uuid)->assertOk()->assertSee('Les coordonnées sont visibles une fois votre structure vérifiée par l’OIC.')
        ->assertDontSee('fret@demo.test')->assertDontSee('Société Démo SA');
    $this->get(FREIGHT_URL.'?onglet=camions')->assertOk()->assertSee('Bouaké → Abidjan')->assertSee('Contacter')
        ->assertSee('Les coordonnées sont visibles une fois votre structure vérifiée par l’OIC.')->assertDontSee('contact@kouassi.test');

    // Structure vérifiée : coordonnées montrées.
    $this->actingAs($this->user)->get(FREIGHT_URL.'?onglet=camions')->assertSee('contact@kouassi.test')->assertSee('Transports Kouassi');
});

test('le transporteur publie des camions puis les retire', function () {
    $this->actingAs($this->carrierUser);
    $this->get(FREIGHT_URL.'?onglet=camions')->assertOk()->assertSee('Des camions disponibles')->assertSee('Publier les camions');

    $this->from(FREIGHT_URL.'?onglet=camions')->post(FREIGHT_URL.'/camions', ['organization' => $this->carrier->uuid, 'origin' => 'Bouaké', 'truck_type' => 'flatbed', 'capacity_t' => '30', 'available_from' => '2026-12-18'])
        ->assertSessionHasErrors(['available_from' => 'La date de disponibilité ne peut pas être passée.']);
    $this->post(FREIGHT_URL.'/camions', [
        'organization' => $this->carrier->uuid, 'origin' => ' Bouaké ', 'destination' => '', 'truck_type' => 'container_carrier',
        'capacity_t' => '40,5', 'trucks_count' => '3', 'available_from' => '2026-12-20', 'available_to' => '2026-12-22',
    ])->assertRedirect(FREIGHT_URL.'?onglet=publications')->assertSessionHas('success');
    $capacity = FreightCapacity::sole();
    expect($capacity)->origin->toBe('Bouaké')->destination->toBeNull()->truck_type->toBe(TruckType::ContainerCarrier)->trucks_count->toBe(3);

    $this->get(FREIGHT_URL.'?onglet=publications')->assertSee('Mes camions publiés (1)')->assertSee('Bouaké → Toutes destinations')->assertSee('Plus disponible');
    $this->actingAs($this->user)->get(FREIGHT_URL.'?onglet=camions')->assertSee('Bouaké → Toutes destinations')->assertSee('Transporteur vérifié · 3 camions')
        ->assertSee('3 × 40,5'."\u{00A0}".'t')->assertSee('Dispo du 20 déc. au 22 déc.')->assertDontSee('Publier les camions');
    $this->post(FREIGHT_URL.'/camions/'.$capacity->uuid.'/cloture')->assertNotFound();

    $this->actingAs($this->carrierUser)->from(FREIGHT_URL.'?onglet=publications')->post(FREIGHT_URL.'/camions/'.$capacity->uuid.'/cloture')
        ->assertRedirect(FREIGHT_URL.'?onglet=publications');
    expect($capacity->fresh()->status)->toBe(FreightCapacityStatus::Taken);
    $this->actingAs($this->user)->post(FREIGHT_URL.'/camions/'.$capacity->uuid.'/cloture')->assertNotFound();
});

test('le titulaire annule une offre ouverte', function () {
    $offer = ($this->offer)();
    $proposal = FreightProposal::factory()->for($offer, 'offer')->create();
    $page = FREIGHT_URL.'/offres/'.$offer->uuid;

    $this->post($page.'/annulation')->assertRedirect($page)->assertSessionHas('success', 'Offre annulée.');
    expect($offer->fresh()->status)->toBe(FreightOfferStatus::Cancelled)->and($proposal->fresh()->status)->toBe(FreightProposalStatus::Rejected);
    $this->get($page)->assertOk()->assertSee('Offre annulée.')->assertDontSee($page.'/annulation"', false);
    $this->from($page)->post($page.'/annulation')->assertRedirect($page)->assertSessionHas('error');
});

test('une offre hors de la place de marché est introuvable pour une autre structure', function () {
    $draft = FreightOffer::factory()->for($this->carrier)->create();
    $awarded = ($this->offer)([], $this->carrier);
    $awarded->forceFill(['status' => FreightOfferStatus::Awarded])->save();
    $proposal = FreightProposal::factory()->for(($this->offer)([], $this->carrier), 'offer')->create();

    foreach ([$draft, $awarded] as $offer) {
        $page = FREIGHT_URL.'/offres/'.$offer->uuid;
        $this->get($page)->assertNotFound();
        $this->get($page.'/modification')->assertNotFound();
        $this->post($page.'/publication')->assertNotFound();
        $this->post($page.'/annulation')->assertNotFound();
    }

    // Offre visible (place de marché), mais la proposition d'un tiers n'existe pas pour cette structure.
    $this->post(FREIGHT_URL.'/offres/'.$proposal->offer->uuid.'/propositions/'.$proposal->uuid.'/acceptation')->assertNotFound();
    // Une proposition cherchée dans une autre offre.
    $this->actingAs(User::factory()->inOrganization($this->carrier)->create())
        ->post(FREIGHT_URL.'/offres/'.$awarded->uuid.'/propositions/'.$proposal->uuid.'/refus')->assertNotFound();
    expect($proposal->fresh()->status)->toBe(FreightProposalStatus::Pending);
});

test('une création envoyée depuis une autre structure est refusée', function () {
    $this->post(FREIGHT_URL.'/offres/nouvelle', ($this->input)(['organization' => Organization::factory()->verified()->create()->uuid]))->assertSessionHas('error');
    $this->post(FREIGHT_URL.'/offres/nouvelle', ($this->input)(['organization' => null]))->assertSessionHasErrors('organization');
    $this->actingAs($this->carrierUser)->post(FREIGHT_URL.'/offres/'.($this->offer)()->uuid.'/propositions', ['price_xof' => '100'])
        ->assertSessionHasErrors('organization');
    expect(FreightOffer::count())->toBe(1)->and(FreightProposal::count())->toBe(0);
});

test('le formulaire complet enregistre un brouillon et l’onglet des publications le liste', function () {
    $this->get(FREIGHT_URL.'/offres/nouvelle')->assertOk()->assertSee('Nouvelle offre de fret')->assertSee('Clôture des propositions')
        ->assertSee('Budget indicatif (FCFA)')->assertDontSee('portail.');
    $this->post(FREIGHT_URL.'/offres/nouvelle', ['organization' => $this->organization->uuid, 'suite' => 'brouillon', 'origin' => 'Abidjan', 'budget_xof' => '1 500 000'])
        ->assertRedirect(FREIGHT_URL.'/offres/'.($offer = FreightOffer::sole())->uuid.'/modification');
    expect($offer)->budget_xof->toBe(1500000)->status->toBe(FreightOfferStatus::Draft);

    $this->get(FREIGHT_URL.'/offres/'.$offer->uuid.'/modification')->assertOk()->assertSee('Brouillon '.$offer->reference)->assertSee('value="Abidjan"', false);
    $this->get(FREIGHT_URL.'?onglet=publications')->assertOk()->assertSee('Mes offres de fret (1)')->assertSee('Abidjan → À préciser')
        ->assertSee('Votre brouillon '.$offer->reference)->assertSee('Compléter');
});

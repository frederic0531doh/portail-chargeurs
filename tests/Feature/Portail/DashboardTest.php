<?php

use App\Enums\BscStatus;
use App\Enums\ConvoyStatus;
use App\Enums\DutStatus;
use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Enums\FreightOfferStatus;
use App\Enums\FreightProposalStatus;
use App\Enums\OrganizationRole;
use App\Enums\ShipperCardStatus;
use App\Enums\VerificationStatus;
use App\Models\BscRequest;
use App\Models\Convoy;
use App\Models\DutDocument;
use App\Models\FieldRequest;
use App\Models\FreightOffer;
use App\Models\FreightProposal;
use App\Models\ObservatoryPublication;
use App\Models\Organization;
use App\Models\SeminarSession;
use App\Models\Service;
use App\Models\ShipperCard;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const ESPACE = 'http://localhost/espace';
const SPACE_EN = 'http://localhost/en/espace';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-19 10:00:00');
    $this->seed(CatalogSeeder::class);
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Cacao Export SARL']);
    $this->user = User::factory()->inOrganization($this->organization)->create(['name' => 'Awa Traoré']);
    $this->actingAs($this->user);

    $this->make = fn (string $model, array $data = [], ?Organization $organization = null, int $count = 1) => Model::unguarded(
        fn () => $model::factory()->count($count)->create(['organization_id' => ($organization ?? $this->organization)->id, ...$data])
    )->first();

    /** Valeur et sous-texte d'un indicateur. */
    $this->kpi = function (string $label, string $url = ESPACE) {
        preg_match('~<span class="ep-sm">'.preg_quote($label, '~').'</span><span class="v">(\d+)</span><span class="ep-xs">([^<]*)</span>~u', $this->get($url)->assertOk()->getContent(), $found);

        return [(int) $found[1], html_entity_decode($found[2])];
    };
    $this->search = fn (string $query, string $url = ESPACE) => $this->get($url.'?q='.urlencode($query))->assertOk();
});

test('une structure sans dossier voit des états vides et l’action utile, sans donnée d’exemple', function (string $url, string $locale) {
    $this->get($url)
        ->assertSeeInOrder(['Awa Traoré', 'Cacao Export SARL · '.__('enums.shipper_profile.importer', locale: $locale)])
        ->assertSee(__('portail.dashboard.account.verified', locale: $locale))->assertSee(__('portail.app.hello', ['name' => 'Awa'], $locale))
        ->assertSee(__('portail.dashboard.empty', locale: $locale))->assertSee(__('portail.dashboard.no_convoy', locale: $locale))
        ->assertSee(__('portail.dashboard.card_none', locale: $locale))->assertSee(__('portail.dashboard.seminar_none', locale: $locale))
        ->assertSee('href="'.$url.'/bsc/nouveau"', false)
        ->assertDontSee(__('portail.example_data', locale: $locale))->assertDontSee(__('portail.draft_text', locale: $locale))
        ->assertDontSee('Société Démo')->assertDontSee('-2026-')->assertDontSee('class="n"', false)->assertDontSee('mx-pulse', false)->assertDontSee('portail.');
})->with([[ESPACE, 'fr'], [SPACE_EN, 'en']]);

test('chaque statut de la structure est expliqué et les boutons suivent la policy', function (VerificationStatus $status, string $badge, ?string $notice, bool $draft) {
    $this->organization->forceFill(['verification_status' => $status, 'rejection_reason' => $status === VerificationStatus::Rejected ? 'RCCM <illisible>' : null])->save();

    $response = $this->get(ESPACE)->assertOk()->assertSee($badge);
    $notice ? $response->assertSee('db-notice', false)->assertSee($notice) : $response->assertDontSee('db-notice', false);
    $draft ? $response->assertSee('Publier une offre de fret') : $response->assertDontSee('Publier une offre de fret')->assertDontSee('/bsc/nouveau');

    $restricted = $status !== VerificationStatus::Verified;
    expect(str_contains($response->getContent(), 'préparer des brouillons'))->toBe($restricted && $draft)
        ->and(str_contains($response->getContent(), 'mais pas préparer ni envoyer'))->toBe(! $draft);
    $status === VerificationStatus::Rejected ? $response->assertSee("Motif\u{00A0}: RCCM <illisible>") : $response->assertDontSee('Motif');
})->with([
    'en attente' => [VerificationStatus::Pending, 'Compte en attente de vérification', 'en attente de vérification par l’OIC', true],
    'vérifiée' => [VerificationStatus::Verified, 'Compte vérifié', null, true],
    'refusée' => [VerificationStatus::Rejected, 'Compte refusé', 'a refusé la vérification', true],
    'suspendue' => [VerificationStatus::Suspended, 'Compte suspendu', 'est suspendue par l’OIC', false],
]);

test('chaque rôle prépare des brouillons ; un agent apprend qui envoie les dossiers', function (OrganizationRole $role) {
    $this->actingAs(User::factory()->inOrganization($this->organization, $role)->create());

    $response = $this->get(ESPACE)->assertOk()->assertSee('/bsc/nouveau')->assertSee('Demander une escorte');
    $role === OrganizationRole::Agent ? $response->assertSee('Leur envoi revient au titulaire') : $response->assertDontSee('Leur envoi revient au titulaire');
})->with(OrganizationRole::cases());

test('les indicateurs et leurs sous-textes suivent les dossiers, au singulier et au pluriel', function () {
    expect(($this->kpi)('BSC en traitement'))->toBe([0, 'Aucune demande en cours'])
        ->and(($this->kpi)('DUT émis ce mois-ci'))->toBe([0, 'Aucun voyage en cours'])
        ->and(($this->kpi)('Convois en route'))->toBe([0, 'Aucun camion suivi'])
        ->and(($this->kpi)('Demandes de terrain'))->toBe([0, 'Aucune demande en cours']);

    ($this->make)(BscRequest::class);
    expect(($this->kpi)('BSC en traitement'))->toBe([0, '1 brouillon à terminer']);

    foreach ([BscStatus::Submitted, BscStatus::InReview, BscStatus::Incomplete, BscStatus::AwaitingPayment, BscStatus::Validated, BscStatus::Rejected, BscStatus::Cancelled] as $status) {
        ($this->make)(BscRequest::class, ['status' => $status]);
    }
    expect(($this->kpi)('BSC en traitement'))->toBe([4, 'Dont 1 à compléter']);
    ($this->make)(BscRequest::class, ['status' => BscStatus::Incomplete]);
    expect(($this->kpi)('BSC en traitement'))->toBe([5, 'Dont 2 à compléter'])
        ->and(($this->kpi)('BSCs in progress', SPACE_EN))->toBe([5, 'Including 2 to be completed']);

    ($this->make)(DutDocument::class, ['status' => DutStatus::InTransit]);
    expect(($this->kpi)('DUT émis ce mois-ci'))->toBe([1, '1 voyage en cours']);
    ($this->make)(DutDocument::class, ['status' => DutStatus::InTransit]);
    expect(($this->kpi)('DUT émis ce mois-ci'))->toBe([2, '2 voyages en cours']);

    $convoys = [($this->make)(Convoy::class, ['status' => ConvoyStatus::EnRoute]), ($this->make)(Convoy::class, ['status' => ConvoyStatus::Stopped]), ($this->make)(Convoy::class, ['status' => ConvoyStatus::Arrived])];
    $vehicles = Vehicle::factory()->count(3)->create(['organization_id' => $this->organization->id]);
    $convoys[0]->vehicles()->attach($vehicles[0]);
    $convoys[2]->vehicles()->attach($vehicles[2]);
    expect(($this->kpi)('Convois en route'))->toBe([2, '1 camion suivi']);
    $convoys[1]->vehicles()->attach([$vehicles[0]->id, $vehicles[1]->id]); // le premier camion n'est compté qu'une fois
    expect(($this->kpi)('Convois en route'))->toBe([2, '2 camions suivis']);

    ($this->make)(FieldRequest::class, ['type' => FieldRequestType::Escort, 'status' => FieldRequestStatus::Submitted]);
    foreach ([FieldRequestStatus::Draft, FieldRequestStatus::Confirmed, FieldRequestStatus::Done] as $status) {
        ($this->make)(FieldRequest::class, ['status' => $status]);
    }
    expect(($this->kpi)('Demandes de terrain'))->toBe([1, 'Escorte à confirmer'])
        ->and(($this->kpi)('Field requests', SPACE_EN))->toBe([1, 'Escort to be confirmed']);
    ($this->make)(FieldRequest::class, ['status' => FieldRequestStatus::InReview]);
    expect(($this->kpi)('Demandes de terrain'))->toBe([2, 'Dont 1 à confirmer']);
});

test('« ce mois-ci » suit le mois du fuseau de l’OIC et la date d’émission', function (string $timezone, string $issuedAt, int $expected) {
    config(['portail.timezone' => $timezone]);
    $this->travelTo('2026-11-10 08:00:00');
    $dut = ($this->make)(DutDocument::class);
    $this->travelTo($issuedAt);
    $dut->transitionTo(DutStatus::Issued);
    $this->travelTo('2026-12-31 14:59:00');

    expect(($this->kpi)('DUT émis ce mois-ci')[0])->toBe($expected);
})->with([
    'dernière seconde de novembre' => ['Africa/Abidjan', '2026-11-30 23:59:59', 0],
    'première seconde de décembre, brouillon de novembre' => ['Africa/Abidjan', '2026-12-01 00:00:00', 1],
    'fuseau décalé, déjà décembre' => ['Asia/Tokyo', '2026-11-30 15:00:00', 1],
    'fuseau décalé, encore novembre' => ['Asia/Tokyo', '2026-11-30 14:59:59', 0],
]);

test('un DUT émis sans historique compte à sa date de création, et un DUT annulé ne compte pas', function () {
    foreach (['2026-11-30 23:59:59', '2026-12-01 00:00:00', '2026-12-18 09:00:00'] as $date) {
        ($this->make)(DutDocument::class, ['status' => DutStatus::Issued, 'created_at' => $date]);
    }
    ($this->make)(DutDocument::class, ['status' => DutStatus::Cancelled]);
    ($this->make)(DutDocument::class);
    expect(($this->kpi)('DUT émis ce mois-ci')[0])->toBe(2);

    $this->travelTo('2027-01-01 00:00:00');
    expect(($this->kpi)('DUT émis ce mois-ci')[0])->toBe(0);
});

test('les cinq dossiers les plus récents sont réunis par date, avec leur badge et un lien qui répond', function () {
    ($this->make)(BscRequest::class, ['reference' => 'BSC-2026-70001', 'status' => BscStatus::Incomplete, 'goods_description' => 'Riz en sacs', 'created_at' => '2026-12-10 08:00:00']);
    ($this->make)(DutDocument::class, ['reference' => 'DUT-2026-70002', 'status' => DutStatus::Issued, 'goods_description' => null, 'created_at' => '2026-12-12 08:00:00']);
    $convoy = ($this->make)(Convoy::class, ['reference' => 'CV-7003']);
    ($this->make)(FieldRequest::class, ['reference' => 'ESC-2026-70003', 'type' => FieldRequestType::Escort, 'status' => FieldRequestStatus::Submitted, 'convoy_id' => $convoy->id, 'created_at' => '2026-12-11 08:00:00']);
    $offer = ($this->make)(FreightOffer::class, ['reference' => 'FRET-2026-70004', 'status' => FreightOfferStatus::Open, 'goods_type' => 'Ciment', 'weight_t' => 28.5, 'created_at' => '2026-12-14 08:00:00']);
    FreightProposal::factory()->count(2)->for($offer, 'offer')->create();
    Model::unguarded(fn () => FreightProposal::factory()->for($offer, 'offer')->create(['status' => FreightProposalStatus::Withdrawn]));
    ($this->make)(FieldRequest::class, ['reference' => 'PARC-2026-70005', 'details' => ['trucks_count' => 1], 'created_at' => '2026-12-13 08:00:00']);
    ($this->make)(BscRequest::class, ['reference' => 'BSC-2026-60000', 'created_at' => '2026-12-01 08:00:00']);

    $html = $this->get(ESPACE)->assertSeeInOrder([
        'FRET-2026-70004', "Offre\u{00A0}: Ciment, 28,5\u{00A0}t · San Pedro → Man · 2 propositions", '14 déc. 2026', 'st--info', 'Ouverte',
        'PARC-2026-70005', 'Parc de stationnement · 1 camion', '13 déc. 2026', 'st--draft', 'Brouillon',
        'DUT-2026-70002', 'Abidjan → Bouaké', '12 déc. 2026', 'st--ok', 'Émis',
        'ESC-2026-70003', 'Escorte convoi CV-7003 · Abidjan → Bouaké', '11 déc. 2026', 'st--wait', 'À confirmer',
        'BSC-2026-70001', 'Riz en sacs · Anvers → Abidjan', '10 déc. 2026', 'st--wait', 'À compléter',
    ], false)->assertDontSee('BSC-2026-60000')->getContent();

    preg_match_all('~<td class="ref"><a href="([^"]+)"~', $html, $links);
    expect($links[1])->toHaveCount(5);
    foreach ($links[1] as $link) {
        $this->get($link)->assertOk();
    }

    $this->get(SPACE_EN)->assertSee('Offer: Ciment, 28.5')->assertSee('Riz en sacs · Antwerp → Abidjan')->assertSee('Dec 14, 2026')
        ->assertSee('href="http://localhost/en/espace/terrain/parcs"', false);
});

test('la recherche porte sur les références et les objets, caractères spéciaux compris', function (string $query, array $found) {
    ($this->make)(BscRequest::class, ['reference' => 'BSC-2026-70001', 'goods_description' => 'Épices 100% bio', 'port_of_loading' => 'THBKK']);
    ($this->make)(BscRequest::class, ['reference' => 'BSC-2026-70002', 'goods_description' => 'Lot_A d’ignames', 'port_of_loading' => 'CNSHA']);
    ($this->make)(DutDocument::class, ['reference' => 'DUT-2026-70003', 'goods_description' => 'Ciment']);
    ($this->make)(FieldRequest::class, ['reference' => 'ERD-2026-70004', 'type' => FieldRequestType::BondedWarehouse, 'details' => ['goods' => 'Pièces détachées']]);
    ($this->make)(FreightOffer::class, ['reference' => 'FRET-2026-70005', 'goods_type' => 'Anacarde']);
    $convoy = ($this->make)(Convoy::class, ['reference' => 'CV-7006', 'destination' => 'Korhogo']);
    ($this->make)(FieldRequest::class, ['reference' => 'ESC-2026-70007', 'type' => FieldRequestType::Escort, 'convoy_id' => $convoy->id]);

    preg_match_all('~<td class="ref"><a [^>]+>([A-Z0-9-]+)<~', ($this->search)($query)->getContent(), $rows);
    expect(collect($rows[1])->sort()->values()->all())->toBe($found);
})->with([
    'référence, sans la casse' => ['dut-2026', ['DUT-2026-70003']],
    'port affiché' => ['Bangkok abidjan', ['BSC-2026-70001']],
    'lettre accentuée' => ['épices', ['BSC-2026-70001']],
    'détail en JSON' => ['PIÈCES détachées', ['ERD-2026-70004']],
    'type de service' => ['entrepôt', ['ERD-2026-70004']],
    'apostrophe droite' => ["d'ignames", ['BSC-2026-70002']],
    'pourcentage' => ['%', ['BSC-2026-70001']],
    'souligné' => ['_', ['BSC-2026-70002']],
    'convoi et son escorte' => ['cv-7006', ['CV-7006', 'ESC-2026-70007']],
    'objet copié' => ['Escorte convoi CV-7006 · Abidjan', ['ESC-2026-70007']],
    'offre' => ['offre : anacarde', ['FRET-2026-70005']],
    'barre oblique' => ['\\', []],
    'point d’exclamation' => ['!', []],
    'guillemet' => ["x' or '1'='1", []],
    'séparateurs seuls' => ['· →', []],
]);

test('une recherche sans résultat ou mal formée répond avec un message, sans interpréter la saisie', function (string $url) {
    ($this->search)('<script>x', $url)->assertSee('&lt;script&gt;x', false)->assertDontSee('<script>x', false)
        ->assertSee(__('portail.dashboard.no_result_text', locale: $url === ESPACE ? 'fr' : 'en'));
    $this->get($url.'?q[]=a')->assertOk();
    $this->get($url.'?q=%FF%FE')->assertOk();
    $this->get($url.'?q=%20')->assertOk()->assertSee(__('portail.app.recent', locale: $url === ESPACE ? 'fr' : 'en'));
    $this->get($url.'?q='.str_repeat('a+', 200))->assertOk();
})->with([ESPACE, SPACE_EN]);

test('une recherche trop large est limitée et le dit', function () {
    ($this->make)(BscRequest::class, count: 21);

    $response = ($this->search)('BSC')->assertSee('Seuls les 20 dossiers les plus récents');
    expect(substr_count($response->getContent(), '<td class="ref">'))->toBe(20);
});

test('aucune donnée d’une autre structure n’apparaît, ni dans les listes, ni dans les compteurs, ni par la recherche', function (string $model, array $data, string $reference) {
    $other = Organization::factory()->verified()->create(['legal_name' => 'Structure Voisine']);
    ($this->make)($model, ['reference' => $reference, 'created_at' => now(), ...$data], $other);

    foreach (['', '?q='.$reference, '?q=abidjan', '?q=2026'] as $query) {
        $html = $this->get(ESPACE.$query)->assertOk()->assertDontSee('Structure Voisine')->assertDontSee('class="n"', false)->getContent();
        expect(str_replace([' value="'.$reference.'"', "«\u{00A0}{$reference}\u{00A0}»", urlencode('?q='.$reference), '?q='.$reference], '', $html))->not->toContain($reference);
    }

    foreach (['BSC en traitement', 'DUT émis ce mois-ci', 'Convois en route', 'Demandes de terrain'] as $label) {
        expect(($this->kpi)($label)[0])->toBe(0);
    }
})->with([
    'BSC' => [BscRequest::class, ['status' => BscStatus::Incomplete], 'BSC-2026-90001'],
    'DUT' => [DutDocument::class, ['status' => DutStatus::InTransit], 'DUT-2026-90002'],
    'convoi' => [Convoy::class, ['status' => ConvoyStatus::EnRoute], 'CV-90003'],
    'terrain' => [FieldRequest::class, ['status' => FieldRequestStatus::Submitted], 'PARC-2026-90004'],
    'fret' => [FreightOffer::class, ['status' => FreightOfferStatus::Open], 'FRET-2026-90005'],
]);

test('le convoi d’une autre structure lié à une demande, sa carte et ses notifications restent invisibles', function () {
    $other = Organization::factory()->verified()->create();
    $convoy = ($this->make)(Convoy::class, ['reference' => 'CV-9100', 'origin' => 'Odienné'], $other);
    ($this->make)(FieldRequest::class, ['reference' => 'ESC-2026-91001', 'type' => FieldRequestType::Escort, 'convoy_id' => $convoy->id]);
    ($this->make)(ShipperCard::class, ['number' => 'CARTE-VOISINE'], $other);
    $neighbour = User::factory()->inOrganization($other)->create();
    DB::table('notifications')->insert(['id' => Str::uuid(), 'type' => 'x', 'notifiable_type' => 'user', 'notifiable_id' => $neighbour->id, 'data' => '{}']);

    $this->get(ESPACE)->assertSee('ESC-2026-91001')->assertDontSee('CV-9100')->assertDontSee('Odienné')->assertDontSee('CARTE-VOISINE')->assertSee('Notifications, aucune non lue');
    ($this->search)('CV-9100')->assertDontSee('ESC-2026-91001');
    ($this->search)('convoi')->assertDontSee('ESC-2026-91001');
});

test('une invitation non acceptée n’ouvre pas les dossiers de la structure', function () {
    $other = Organization::factory()->verified()->create();
    $this->user->organizations()->attach($other, ['role' => OrganizationRole::Owner, 'accepted_at' => null]);
    ($this->make)(BscRequest::class, ['reference' => 'BSC-2026-92001'], $other);

    $this->get(ESPACE)->assertDontSee('BSC-2026-92001');
});

test('les convois n’affichent que ce qui existe en base', function () {
    $bare = ($this->make)(Convoy::class, ['reference' => 'CV-8001', 'status' => ConvoyStatus::EnRoute]);
    $this->get(ESPACE)->assertSee('<b>CV-8001</b><span>En route</span>', false)
        ->assertDontSee('arrivée estimée')->assertDontSee('role="progressbar"', false)->assertDontSee('mx-pulse', false)->assertDontSee('dernière position');

    $bare->forceFill(['eta' => '2026-12-19 17:40', 'progress' => 62, 'escorted' => true, 'last_position_at' => now()->subMinutes(5)])->save();
    $this->get(ESPACE)->assertSee('Escorté')->assertSee("arrivée estimée 17\u{00A0}h\u{00A0}40")->assertSee('aria-valuenow="62"', false)->assertSee('En direct');

    $bare->forceFill(['eta' => '2026-12-20 09:00', 'escorted' => false, 'last_position_at' => '2026-12-18 06:05'])->save();
    $this->get(ESPACE)->assertSee('Géolocalisé')->assertSee("arrivée estimée demain 9\u{00A0}h")->assertSee("dernière position 18 déc. 6\u{00A0}h\u{00A0}05")->assertDontSee('En direct');
    $this->get(SPACE_EN)->assertSee('estimated arrival tomorrow 9:00 AM')->assertSee('last position Dec 18 6:05 AM');

    ($this->make)(Convoy::class, ['status' => ConvoyStatus::Stopped], count: 3);
    ($this->make)(Convoy::class, ['status' => ConvoyStatus::Planned]);
    $response = $this->get(ESPACE)->assertSee('Et 1 autre convoi en route');
    expect(substr_count($response->getContent(), '<div class="db-convoy">'))->toBe(3);
});

test('le menu compte les dossiers en cours et la cloche les notifications non lues', function () {
    ($this->make)(BscRequest::class, ['status' => BscStatus::InReview], count: 2);
    ($this->make)(BscRequest::class);
    ($this->make)(Convoy::class, ['status' => ConvoyStatus::Stopped]);
    ($this->make)(FieldRequest::class, ['type' => FieldRequestType::Transit, 'status' => FieldRequestStatus::InReview]);
    foreach ([null, null, now()] as $readAt) {
        DB::table('notifications')->insert(['id' => Str::uuid(), 'type' => 'x', 'notifiable_type' => 'user', 'notifiable_id' => $this->user->id, 'data' => '{}', 'read_at' => $readAt]);
    }

    foreach ([ESPACE, ESPACE.'/bsc'] as $url) { // les mêmes compteurs sur tous les écrans de l'espace
        $html = $this->get($url)->assertSee('Notifications, 2 non lues')->assertSee('href="http://localhost/espace/notifications"', false)->assertSee('Cacao Export SARL')->getContent();
        preg_match_all('~href="http://localhost/espace/([a-z/]+)" class="sb-a[^"]*"[^>]*>.*?</a>~s', $html, $items, PREG_SET_ORDER);
        $counts = collect($items)->mapWithKeys(fn (array $item) => [$item[1] => preg_match('~aria-hidden="true">(\d+)<~', $item[0], $n) ? (int) $n[1] : 0])->filter()->all();
        expect($counts)->toBe(['bsc' => 2, 'convois' => 1, 'terrain/transit' => 1]);
    }
    $this->get(ESPACE.'/notifications')->assertOk();
});

test('la carte, le prochain séminaire et les services viennent de la base', function () {
    ($this->make)(ShipperCard::class, ['status' => ShipperCardStatus::Active]);
    SeminarSession::factory()->create(['title_fr' => 'Session passée', 'starts_at' => '2026-12-01 09:00:00']);
    SeminarSession::factory()->create(['title_fr' => 'Session brouillon', 'starts_at' => '2026-12-20 09:00:00', 'is_published' => false]);
    SeminarSession::factory()->create(['title_fr' => 'Session sans date', 'starts_at' => null]);
    $this->get(ESPACE)->assertSee('Carte du chargeur active')->assertSee('N° [à fournir] · valide jusqu’au [à fournir]')
        ->assertSeeInOrder(['Session sans date', '[à fournir] · Abidjan'])->assertDontSee('Session passée')->assertDontSee('Session brouillon');

    ShipperCard::query()->sole()->forceFill(['number' => 'C-77', 'expires_at' => '2027-03-01 00:00:00', 'status' => ShipperCardStatus::Expiring])->save();
    SeminarSession::factory()->create(['title_fr' => 'Session de janvier', 'starts_at' => '2027-01-15 09:00:00', 'city' => 'Bouaké']);
    Service::firstWhere('slug', 'escorte')->update(['is_published' => false]);
    $html = $this->get(ESPACE)->assertSee('Carte du chargeur à renouveler')->assertSee('N° C-77 · valide jusqu’au 1 mars 2027')
        ->assertSeeInOrder(['Session de janvier', '15 janv. 2027 · Bouaké'])->getContent();
    expect(substr_count($html, 'class="svc"'))->toBe(11);
});

test('la dernière publication de l’Observatoire est la plus récente lisible par le chargeur, réservée comprise', function () {
    ObservatoryPublication::factory()->create(['title_fr' => 'Bulletin public', 'published_at' => '2026-12-01 10:00:00']);
    ObservatoryPublication::factory()->create(['title_fr' => 'Étude réservée', 'published_at' => '2026-12-10 10:00:00', 'is_public' => false]);
    ObservatoryPublication::factory()->create(['title_fr' => 'Rapport non publié', 'published_at' => '2026-12-15 10:00:00', 'is_published' => false]);
    ObservatoryPublication::factory()->create(['title_fr' => 'Bulletin à paraître', 'published_at' => '2026-12-30 10:00:00']);

    $this->get(ESPACE)->assertOk()->assertSeeInOrder([__('portail.dashboard.publication'), 'Étude réservée', '10 déc. 2026'])
        ->assertDontSee('Rapport non publié')->assertDontSee('Bulletin à paraître')->assertDontSee('Bulletin public');
});

test('le prochain séminaire n’est jamais une session annulée', function () {
    SeminarSession::factory()->create(['title_fr' => 'Session annulée', 'starts_at' => '2027-01-05 09:00:00', 'cancelled_at' => now()]);
    SeminarSession::factory()->create(['title_fr' => 'Session maintenue', 'starts_at' => '2027-01-20 09:00:00']);

    $this->get(ESPACE)->assertSee('Session maintenue')->assertDontSee('Session annulée');
});

test('le nombre de requêtes SQL reste stable quand les dossiers augmentent', function (string $query) {
    $fill = function () {
        $convoy = ($this->make)(Convoy::class, ['status' => ConvoyStatus::EnRoute]);
        $convoy->vehicles()->attach(Vehicle::factory()->create(['organization_id' => $this->organization->id]));
        ($this->make)(BscRequest::class, ['status' => BscStatus::InReview]);
        ($this->make)(DutDocument::class, ['status' => DutStatus::InTransit]);
        ($this->make)(FieldRequest::class, ['type' => FieldRequestType::Escort, 'status' => FieldRequestStatus::Submitted, 'convoy_id' => $convoy->id]);
        FreightProposal::factory()->for(($this->make)(FreightOffer::class, ['status' => FreightOfferStatus::Open]), 'offer')->create();
    };
    $count = function () use ($query) {
        $this->actingAs($this->user->fresh());
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(ESPACE.$query)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $fill();
    $this->get(ESPACE); // remplit le cache des paramètres
    $few = $count();
    foreach (range(1, 12) as $i) {
        $fill();
    }

    expect($count())->toBe($few)->and($few)->toBeLessThanOrEqual(23); // dont le compteur des tickets du menu
})->with(['', '?q=2026']);

test('les dossiers de démonstration donnent les chiffres attendus', function () {
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::firstWhere('email', 'aminata.kone@societe-demo.example'));

    $this->get(ESPACE)->assertSee('Bonjour, Aminata')->assertSee('Société Démo SA · Importateur');
    expect(($this->kpi)('BSC en traitement'))->toBe([2, 'Dont 1 à compléter'])
        ->and(($this->kpi)('Convois en route'))->toBe([2, '9 camions suivis'])
        ->and(($this->kpi)('Demandes de terrain'))->toBe([2, 'Dont 1 à confirmer']);
});

test('les textes français du portail gardent leur ponctuation sur la même ligne', function () {
    foreach (Arr::dot(require lang_path('fr/portail.php')) as $key => $text) {
        // « : » suivi d'une lettre est un paramètre de traduction (:name).
        expect(preg_match('/ [?!;»]| :(?![A-Za-z_])|« /u', (string) $text))->toBe(0, $key);
    }
});

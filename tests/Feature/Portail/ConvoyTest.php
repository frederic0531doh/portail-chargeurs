<?php

use App\Enums\ConvoyEventType;
use App\Enums\ConvoyStatus;
use App\Enums\DutStatus;
use App\Enums\OrganizationRole;
use App\Enums\VerificationStatus;
use App\Models\Checkpoint;
use App\Models\Convoy;
use App\Models\ConvoyEvent;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePosition;
use App\Support\Convoy\ConvoyShareLink;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const CONVOY_URL = 'http://localhost/espace/convois';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-19 10:42:00');
    Notification::fake();
    Queue::fake();
    $this->seed(CatalogSeeder::class);
    $this->organization = Organization::factory()->verified()->create();
    $this->user = User::factory()->inOrganization($this->organization)->create();
    $this->actingAs($this->user);

    /** Convoi de la structure, avec ses véhicules. */
    $this->convoy = function (ConvoyStatus $status = ConvoyStatus::EnRoute, array $data = [], ?Organization $organization = null, int $vehicles = 1) {
        $organization ??= $this->organization;
        $convoy = Convoy::factory()->for($organization)->status($status)->create(['created_at' => now()->subHours(3), ...$data]);
        $convoy->vehicles()->attach(Vehicle::factory()->for($organization)->tracked()->count($vehicles)->create());

        return $convoy->fresh();
    };
});

test('la carte liste les convois de la structure, avec dernières positions et points de passage', function () {
    $convoy = ($this->convoy)(ConvoyStatus::EnRoute, ['reference' => 'CV-0412', 'origin' => 'Abidjan', 'destination' => 'Bouaké', 'escorted' => true]);
    $vehicle = $convoy->vehicles->first();
    VehiclePosition::factory()->for($vehicle)->create(['lat' => 6.8, 'lng' => -5.2, 'speed_kmh' => 64, 'recorded_at' => now()->subMinutes(2)]);
    $checkpoint = Checkpoint::factory()->create(['name' => 'Yamoussoukro']);
    ConvoyEvent::factory()->for($convoy)->create(['type' => ConvoyEventType::CheckpointPassed, 'checkpoint_id' => $checkpoint->id, 'occurred_at' => now()->subHour()]);
    ($this->convoy)(ConvoyStatus::EnRoute, ['reference' => 'CV-9999'], Organization::factory()->verified()->create());
    ($this->convoy)(ConvoyStatus::Cancelled, ['reference' => 'CV-0001']);

    $this->get(CONVOY_URL)->assertOk()
        ->assertSee('Géolocalisation des convois')->assertSee('Mes convois (1)')->assertSee('CV-0412')->assertSee('Abidjan → Bouaké · 1 camion')
        ->assertSee('64'."\u{00A0}".'km/h')->assertSee($vehicle->plate)->assertSee('lat. 6,80000')->assertSee('Yamoussoukro')
        ->assertSee('Progression non calculée')->assertSee('Positions à jour à')
        ->assertSee('Alertes de zone (geofencing)')->assertSee('[à fournir]')
        ->assertSee(CONVOY_URL.'/'.$convoy->uuid.'/partage"', false)
        ->assertDontSee('CV-9999')->assertDontSee('Données d’exemple')->assertDontSee('portail.');

    // La liste complète garde le convoi annulé.
    $this->get(CONVOY_URL)->assertSee('Tous mes convois')->assertSee('CV-0001');
    $this->get('http://localhost/en/espace/convois')->assertOk()->assertSee('Convoy geolocation')->assertSee('My convoys (1)')->assertDontSee('portail.');
});

test('sans convoi, la carte propose d’ajouter des véhicules', function () {
    $this->get(CONVOY_URL)->assertOk()->assertSee('Aucun convoi pour le moment')->assertSee(CONVOY_URL.'/vehicules"', false)
        ->assertSee(CONVOY_URL.'/nouveau"', false);
});

test('parcours : véhicule, convoi avec DUT, départ, arrivée', function () {
    $this->get(CONVOY_URL.'/vehicules')->assertOk()->assertSee('Ajouter un véhicule');
    $this->post(CONVOY_URL.'/vehicules', ['organization' => $this->organization->uuid, 'plate' => ' 1234 ab  01 ', 'type' => 'flatbed'])
        ->assertRedirect(CONVOY_URL.'/vehicules')->assertSessionHas('success');
    $vehicle = Vehicle::sole();
    expect($vehicle)->plate->toBe('1234 AB 01')->organization_id->toBe($this->organization->id);

    $dut = dutAt(DutStatus::Issued, $this->organization, ['tractor_plate' => '1234-AB-01']);
    $other = dutAt(DutStatus::Issued, $this->organization, ['tractor_plate' => '9999 ZZ 01']);
    $zone = Checkpoint::factory()->create(['name' => 'Zone de Bouaké']);
    $this->get(CONVOY_URL.'/nouveau')->assertOk()->assertSee($vehicle->plate)->assertSee($dut->reference)->assertDontSee($other->reference)
        ->assertSee('Zone de Bouaké')->assertDontSee('portail.');

    $this->post(CONVOY_URL.'/nouveau', [
        'organization' => $this->organization->uuid, 'cle' => (string) Str::uuid(), 'origin' => 'Abidjan', 'destination' => 'Bouaké',
        'eta' => '2026-12-20', 'eta_time' => '17:40', 'destination_checkpoint_uuid' => $zone->uuid,
        'vehicules' => [$vehicle->uuid], 'dut' => [$vehicle->uuid => $dut->uuid],
    ])->assertRedirect(CONVOY_URL.'/'.($convoy = Convoy::sole())->uuid)->assertSessionHas('success');
    expect($convoy)->status->toBe(ConvoyStatus::Planned)->destination_checkpoint_id->toBe($zone->id)
        ->and($convoy->eta->toIso8601String())->toBe('2026-12-20T17:40:00+00:00')
        ->and($dut->fresh()->convoy_id)->toBe($convoy->id);

    $page = CONVOY_URL.'/'.$convoy->uuid;
    $this->get($page)->assertOk()->assertSee('Ce convoi n’est pas encore parti.')->assertSee($dut->reference)
        ->assertSee($page.'/depart"', false)->assertSee($page.'/annulation"', false)->assertDontSee($page.'/arrivee"', false)->assertDontSee('portail.');

    $this->post($page.'/depart')->assertRedirect($page);
    expect($convoy->fresh()->status)->toBe(ConvoyStatus::EnRoute)->and($dut->fresh()->status)->toBe(DutStatus::InTransit);
    $this->get($page)->assertSee($page.'/arrivee"', false)->assertDontSee($page.'/annulation"', false);

    $this->post($page.'/arrivee')->assertRedirect($page);
    expect($convoy->fresh()->status)->toBe(ConvoyStatus::Arrived)->and($dut->fresh()->status)->toBe(DutStatus::Delivered);
    $this->get($page)->assertOk()->assertSee('Le convoi est arrivé.')->assertSee('Enregistrée par votre structure')
        ->assertDontSee($page.'/partage"', false)->assertDontSee($page.'/arrivee"', false);
});

test('les erreurs du domaine s’affichent sous le bon véhicule et la saisie est gardée', function () {
    $busy = ($this->convoy)(ConvoyStatus::Planned)->vehicles->first();
    $free = Vehicle::factory()->for($this->organization)->create();
    $foreign = dutAt(DutStatus::Issued, $this->organization, ['tractor_plate' => 'AUTRE 01']);

    $input = [
        'organization' => $this->organization->uuid, 'origin' => 'Abidjan', 'destination' => 'Bouaké',
        'vehicules' => [$free->uuid], 'dut' => [$free->uuid => $foreign->uuid],
    ];
    $this->from(CONVOY_URL.'/nouveau')->post(CONVOY_URL.'/nouveau', $input)->assertRedirect(CONVOY_URL.'/nouveau')->assertSessionHasErrors('vehicles.0.dut_uuid');
    $this->from(CONVOY_URL.'/nouveau')->followingRedirects()->post(CONVOY_URL.'/nouveau', $input)
        ->assertSee('L’immatriculation du tracteur de ce DUT n’est pas celle du véhicule.')->assertSee('aria-invalid="true" aria-describedby="v-'.$free->uuid.'-dut-erreur"', false)
        ->assertSee('value="Abidjan"', false)->assertDontSee($busy->plate);

    $this->post(CONVOY_URL.'/nouveau', ['organization' => $this->organization->uuid, 'origin' => 'A', 'destination' => 'B', 'eta_time' => '10:00'])
        ->assertSessionHasErrors(['vehicles' => 'Choisissez au moins un véhicule.', 'eta']);
    expect(Convoy::count())->toBe(1);
});

test('une création envoyée depuis une autre structure est refusée', function () {
    $vehicle = Vehicle::factory()->for($this->organization)->create();
    $this->post(CONVOY_URL.'/nouveau', ['organization' => Organization::factory()->create()->uuid, 'origin' => 'A', 'destination' => 'B', 'vehicules' => [$vehicle->uuid]])
        ->assertSessionHas('error');
    $this->post(CONVOY_URL.'/vehicules', ['plate' => '1111 AA 01'])->assertSessionHasErrors('organization');
    expect(Convoy::count())->toBe(0)->and(Vehicle::count())->toBe(1);
});

test('un convoi d’une autre structure est introuvable', function () {
    $convoy = ($this->convoy)(ConvoyStatus::Planned, [], Organization::factory()->verified()->create());
    $page = CONVOY_URL.'/'.$convoy->uuid;

    $this->get($page)->assertNotFound();
    $this->getJson($page.'/positions')->assertNotFound();
    $this->post($page.'/depart')->assertNotFound();
    $this->post($page.'/partage')->assertNotFound();
    expect($convoy->fresh()->status)->toBe(ConvoyStatus::Planned);
});

test('un membre suit les convois sans pouvoir agir', function () {
    $convoy = ($this->convoy)(ConvoyStatus::Planned);
    $this->actingAs(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());
    $page = CONVOY_URL.'/'.$convoy->uuid;

    $this->get($page)->assertOk()->assertSee('Avec votre rôle, vous suivez les convois.')
        ->assertDontSee($page.'/depart"', false)->assertDontSee($page.'/partage"', false)->assertDontSee($page.'/annulation"', false);
    $this->post($page.'/depart')->assertForbidden();
    $this->get(CONVOY_URL)->assertDontSee(CONVOY_URL.'/nouveau"', false)->assertSee('Leur création revient au titulaire');
    $this->get(CONVOY_URL.'/nouveau')->assertRedirect(CONVOY_URL);
    $this->get(CONVOY_URL.'/vehicules')->assertOk()->assertDontSee('Ajouter le véhicule');
    expect($convoy->fresh()->status)->toBe(ConvoyStatus::Planned);
});

test('une structure en attente ne crée pas de convoi', function () {
    $this->organization->forceFill(['verification_status' => VerificationStatus::Pending])->save();

    $this->get(CONVOY_URL)->assertSee('La création de convois s’ouvrira dès que l’OIC aura vérifié votre structure.');
    $this->get(CONVOY_URL.'/nouveau')->assertRedirect(CONVOY_URL);
});

test('une action refusée par le domaine revient avec un message', function () {
    $convoy = ($this->convoy)(ConvoyStatus::EnRoute);
    $page = CONVOY_URL.'/'.$convoy->uuid;

    $this->from($page)->post($page.'/depart')->assertRedirect($page)->assertSessionHas('error');
    $this->from($page)->post($page.'/annulation')->assertRedirect($page)->assertSessionHas('error');
    expect($convoy->fresh()->status)->toBe(ConvoyStatus::EnRoute);
});

test('l’annulation d’un convoi planifié libère ses DUT', function () {
    $convoy = ($this->convoy)(ConvoyStatus::Planned);
    $dut = dutAt(DutStatus::Issued, $this->organization, ['convoy_id' => $convoy->id]);

    $this->post(CONVOY_URL.'/'.$convoy->uuid.'/annulation')->assertRedirect(CONVOY_URL.'/'.$convoy->uuid);
    expect($convoy->fresh()->status)->toBe(ConvoyStatus::Cancelled)->and($dut->fresh()->convoy_id)->toBeNull();
});

test('les positions s’actualisent par interrogation, à partir de la dernière date reçue', function () {
    $convoy = ($this->convoy)(ConvoyStatus::EnRoute, [], null, 2);
    [$first, $second] = $convoy->vehicles;
    VehiclePosition::factory()->for($first)->create(['lat' => 5.3, 'lng' => -4.0, 'recorded_at' => now()->subMinutes(10)]);
    VehiclePosition::factory()->for($second)->create(['lat' => 5.4, 'lng' => -4.1, 'recorded_at' => now()->subMinutes(5)]);
    VehiclePosition::factory()->for($first)->create(['recorded_at' => now()->subDays(3)]); // avant le convoi

    $data = $this->getJson(CONVOY_URL.'/'.$convoy->uuid.'/positions')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
    expect($data['vehicles'])->toHaveCount(2)->and($data['vehicles'][0]['positions'])->toHaveCount(1)
        ->and($data['has_more'])->toBeFalse()->and($data['status'])->toBe('en_route');

    $this->getJson(CONVOY_URL.'/'.$convoy->uuid.'/positions?depuis='.urlencode($data['until']))->assertOk()->assertJsonPath('vehicles', []);
    $this->getJson(CONVOY_URL.'/'.$convoy->uuid.'/positions?depuis=hier')->assertUnprocessable();

    $latest = $this->getJson(CONVOY_URL.'/positions')->assertOk()->json('convoys.0');
    expect($latest['uuid'])->toBe($convoy->uuid)->and($latest['vehicles'][1]['position']['lat'])->toBe(5.4);
});

test('le partage donne un lien public qui ne montre ni immatriculation ni structure', function () {
    $convoy = ($this->convoy)(ConvoyStatus::EnRoute, ['reference' => 'CV-0412']);
    $plate = $convoy->vehicles->first()->plate;
    VehiclePosition::factory()->for($convoy->vehicles->first())->create(['lat' => 6.1, 'lng' => -5.0, 'recorded_at' => now()->subMinute()]);
    $page = CONVOY_URL.'/'.$convoy->uuid;

    $this->post($page.'/partage')->assertRedirect($page);
    $html = $this->get($page)->assertSee('Lien de suivi')->assertSee('Valable jusqu’au')->getContent();
    preg_match('~value="https?://[^/"]+(/suivi/[^"]+)"~', $html, $link);
    $link[1] = 'http://localhost'.$link[1];
    $this->get($page)->assertDontSee('/suivi/'); // affiché une seule fois

    auth()->logout();
    $this->get($link[1])->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('CV-0412')->assertSee('En route')->assertSee('Véhicule 1')->assertSee('lat. 6,10000')
        ->assertDontSee($plate)->assertDontSee($this->organization->legal_name)->assertDontSee('portail.');

    $convoy->forceFill(['status' => ConvoyStatus::Cancelled])->save();
    $this->get($link[1])->assertNotFound()->assertSee('Lien de suivi invalide ou expiré')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('un lien de suivi falsifié ou expiré est introuvable', function () {
    $convoy = ($this->convoy)(ConvoyStatus::EnRoute);
    $token = ConvoyShareLink::create($convoy)['token'];

    $this->get('http://localhost/suivi/inconnu')->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
    $this->get('http://localhost/suivi/'.substr($token, 0, -1).(str_ends_with($token, '0') ? '1' : '0'))->assertNotFound();
    $this->get('http://localhost/en/suivi/'.$token)->assertOk()->assertSee('Convoy tracking');
    $this->travel(25)->hours();
    $this->get('http://localhost/suivi/'.$token)->assertNotFound();
});

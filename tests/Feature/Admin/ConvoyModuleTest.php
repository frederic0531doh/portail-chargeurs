<?php

use App\Enums\CheckpointKind;
use App\Enums\ConvoyEventType;
use App\Enums\ConvoyStatus;
use App\Enums\StaffRole;
use App\Models\ActivityLog;
use App\Models\ApiClient;
use App\Models\Checkpoint;
use App\Models\Convoy;
use App\Models\ConvoyEvent;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePosition;
use App\Support\Admin\DashboardData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Structure Exemple']);
});

function actingFleetSupervisor(): User
{
    test()->actingAs($supervisor = confirmedAgent(StaffRole::FleetSupervisor));

    return $supervisor;
}

/** Convoi de la structure du test, avec ses véhicules. */
function adminConvoy(ConvoyStatus $status = ConvoyStatus::EnRoute, array $vehicles = [], array $data = []): Convoy
{
    $convoy = Convoy::factory()->status($status)->for(test()->organization)->create($data);

    foreach ($vehicles as $vehicle) {
        $convoy->vehicles()->attach($vehicle->id);
    }

    return $convoy;
}

function adminConvoyAlert(Convoy $convoy, array $data = []): ConvoyEvent
{
    return ConvoyEvent::factory()->for($convoy)->create(['type' => ConvoyEventType::LongStop, 'occurred_at' => now()->subHour(), ...$data]);
}

test('seul un superviseur de flotte ouvre le module et agit', function (?StaffRole $role) {
    $convoy = adminConvoy();
    $alert = adminConvoyAlert($convoy);
    $vehicle = Vehicle::factory()->for($this->organization)->create();
    $checkpoint = Checkpoint::factory()->create();
    $client = ApiClient::factory()->create();
    $this->actingAs($role ? confirmedAgent($role) : User::factory()->inOrganization($this->organization)->create());

    foreach (['/admin/convois', route('admin.convoys.show', $convoy), '/admin/convois/alertes', '/admin/convois/vehicules', '/admin/convois/points-de-controle',
        '/admin/convois/points-de-controle/nouveau', route('admin.convoys.checkpoints.edit', $checkpoint), '/admin/convois/telematique'] as $page) {
        $this->get($page)->assertForbidden();
    }
    $this->post(route('admin.convoys.alerts.acknowledge', $alert))->assertForbidden();
    $this->post(route('admin.convoys.alerts.acknowledge-many'), ['selection' => [$alert->id]])->assertForbidden();
    $this->post(route('admin.convoys.vehicles.tracker', $vehicle), ['tracker_id' => 'TRK-1'])->assertForbidden();
    $this->post(route('admin.convoys.checkpoints.store'), ['name' => 'Point', 'kind' => 'city', 'lat' => 5, 'lng' => -4, 'radius_m' => 500])->assertForbidden();
    $this->put(route('admin.convoys.checkpoints.update', $checkpoint), ['name' => 'Point', 'kind' => 'city', 'lat' => 5, 'lng' => -4, 'radius_m' => 500])->assertForbidden();
    $this->post(route('admin.convoys.telemetry.deactivate', $client))->assertForbidden();

    expect($alert->fresh()->acknowledged_at)->toBeNull()
        ->and($vehicle->fresh()->tracker_id)->toBeNull()
        ->and(Checkpoint::count())->toBe(1)
        ->and($client->fresh()->is_active)->toBeTrue();
})->with([...collect(StaffRole::cases())->reject(fn ($role) => in_array($role, [StaffRole::SuperAdmin, StaffRole::FleetSupervisor], true))->mapWithKeys(fn ($role) => [$role->value => [$role]])->all(), 'chargeur' => [null]]);

test('la liste des convois se filtre par statut et se cherche par immatriculation', function () {
    $truck = Vehicle::factory()->for($this->organization)->create(['plate' => '1234 AB 01']);
    $moving = adminConvoy(ConvoyStatus::EnRoute, [$truck], ['reference' => 'CV-0001', 'destination' => 'Bouaké']);
    adminConvoy(ConvoyStatus::Planned, [], ['reference' => 'CV-0002', 'destination' => 'Korhogo']);
    adminConvoyAlert($moving);
    actingFleetSupervisor();

    $this->get('/admin/convois')->assertOk()->assertSee(['CV-0001', 'CV-0002', 'Structure Exemple'])
        ->assertSeeHtml('href="'.route('admin.convoys.show', $moving).'"')
        ->assertSeeHtml('href="'.route('admin.convoys.alerts.index', ['convoi' => $moving->uuid]).'"')
        ->assertSeeHtml('data-queue="convoys"');
    $this->get('/admin/convois?statut=planned')->assertSee('CV-0002')->assertDontSee('CV-0001');
    $this->get('/admin/convois?q=1234-AB01')->assertSee('CV-0001')->assertDontSee('CV-0002');
    $this->get('/admin/convois?q=Korhogo')->assertSee('CV-0002')->assertDontSee('CV-0001');
    $this->get('/admin/convois?q=introuvable')->assertSee('Aucun convoi ne correspond à ces critères.');
});

test('la fiche montre les véhicules, leur dernière position et les événements', function () {
    $tracked = Vehicle::factory()->for($this->organization)->tracked('TRK-42')->create(['plate' => '1234 AB 01']);
    $silent = Vehicle::factory()->for($this->organization)->create(['plate' => '5678 CD 01']);
    $convoy = adminConvoy(ConvoyStatus::Stopped, [$tracked, $silent], ['reference' => 'CV-0007', 'created_at' => now()->subHours(2)]);
    VehiclePosition::factory()->for($tracked)->create(['lat' => 5.3, 'lng' => -4.0, 'recorded_at' => now()->subMinutes(30)]);
    VehiclePosition::factory()->for($tracked)->create(['lat' => 6.8276228, 'lng' => -5.2893433, 'speed_kmh' => 0, 'recorded_at' => now()->subMinutes(5)]);
    adminConvoyAlert($convoy, ['data' => ['vehicle' => $tracked->uuid, 'minutes' => 45, 'lat' => 6.8276228, 'lng' => -5.2893433]]);
    adminConvoyAlert($convoy, ['type' => ConvoyEventType::GeofenceExit, 'acknowledged_at' => now(), 'acknowledged_by' => confirmedAgent(StaffRole::FleetSupervisor)->id]);
    ConvoyEvent::factory()->for($convoy)->create(['type' => ConvoyEventType::CheckpointPassed, 'checkpoint_id' => Checkpoint::factory()->create(['name' => 'Yamoussoukro'])->id]);
    actingFleetSupervisor();

    $this->get(route('admin.convoys.show', $convoy))->assertOk()
        ->assertSee(['CV-0007', 'Structure Exemple', '1234 AB 01', 'TRK-42', '5678 CD 01', '6.82762, -5.28934', '0 km/h', 'Arrêt de 45 min', 'Yamoussoukro', 'Sortie de corridor', '1 alerte à traiter'])
        ->assertSee('Voir sur OpenStreetMap (site externe)')
        ->assertSeeHtml('href="https://www.openstreetmap.org/?mlat=6.82762&amp;mlon=-5.28934#map=14/6.82762/-5.28934"')
        ->assertDontSee('5.30000, -4.00000')
        ->assertSee('Inconnue (aucun tracé de référence)');
});

test('un superviseur acquitte une alerte une seule fois, au journal, et le badge baisse', function () {
    $convoy = adminConvoy();
    $alert = adminConvoyAlert($convoy);
    $other = adminConvoyAlert($convoy, ['occurred_at' => now()->subMinutes(10)]);
    $supervisor = actingFleetSupervisor();

    $this->get('/admin/convois/alertes')->assertOk()->assertSee($convoy->reference)->assertSeeHtml('data-queue="convoys">2');
    $this->post(route('admin.convoys.alerts.acknowledge', $alert))
        ->assertRedirect(route('admin.convoys.alerts.index'))->assertSessionHas('success');

    expect($alert->fresh()->acknowledged_at)->not->toBeNull()
        ->and($alert->fresh()->acknowledged_by)->toBe($supervisor->id)
        ->and(ActivityLog::query()->where('action', 'convoy_event.acknowledged')->whereMorphedTo('subject', $convoy)->where('user_id', $supervisor->id)->exists())->toBeTrue();

    $this->get('/admin/convois/alertes')->assertSeeHtml('data-queue="convoys">1');
    $this->get('/admin/convois/alertes?etat=acknowledged')->assertOk()->assertSee($supervisor->name);

    $this->post(route('admin.convoys.alerts.acknowledge', $alert))->assertSessionHas('error', 'Cette alerte a déjà été traitée.');
    $this->post(route('admin.convoys.alerts.acknowledge', $other), ['retour' => 'convoi'])->assertRedirect(route('admin.convoys.show', $convoy));

    $passed = ConvoyEvent::factory()->for($convoy)->create(['type' => ConvoyEventType::CheckpointPassed]);
    $this->post(route('admin.convoys.alerts.acknowledge', $passed))->assertSessionHas('error', 'Cet événement n’est pas une alerte.');
    expect($passed->fresh()->acknowledged_at)->toBeNull();
});

test('les alertes s’acquittent par lot', function () {
    $convoy = adminConvoy();
    $first = adminConvoyAlert($convoy);
    $second = adminConvoyAlert($convoy, ['type' => ConvoyEventType::GeofenceExit]);
    $done = adminConvoyAlert($convoy, ['acknowledged_at' => now()->subDay()]);
    actingFleetSupervisor();

    $this->post(route('admin.convoys.alerts.acknowledge-many'), [])->assertSessionHasErrors('selection');
    $this->post(route('admin.convoys.alerts.acknowledge-many'), ['selection' => [$first->id, $second->id, $done->id]])
        ->assertSessionHas('success', '2 alertes acquittées. 1 était déjà traitée.');

    expect(ConvoyEvent::query()->pendingAlerts()->count())->toBe(0)
        ->and($done->fresh()->acknowledged_at->isSameDay(now()->subDay()))->toBeTrue();
    $this->post(route('admin.convoys.alerts.acknowledge-many'), ['selection' => [$first->id]])->assertSessionHas('error');
});

test('le tableau de bord ne compte que les alertes à acquitter', function () {
    $convoy = adminConvoy();
    adminConvoyAlert($convoy);
    adminConvoyAlert($convoy, ['acknowledged_at' => now()]);
    $supervisor = actingFleetSupervisor();
    $data = app(DashboardData::class);

    expect(collect($data->stats($supervisor))->pluck('value', 'label')->all())->toBe(['Alertes convois' => 1])
        ->and($data->recentAlerts($supervisor))->toHaveCount(1);
    $this->get('/admin')->assertOk()->assertSeeHtml('href="'.route('admin.convoys.show', $convoy).'"');
});

test('un superviseur attribue, refuse et retire un boîtier', function () {
    $vehicle = Vehicle::factory()->for($this->organization)->create(['plate' => '1234 AB 01']);
    Vehicle::factory()->tracked('TRK-PRIS')->create();
    actingFleetSupervisor();

    $this->get('/admin/convois/vehicules')->assertOk()->assertSee(['1234 AB 01', 'Structure Exemple', 'Attribuer un boîtier']);
    $this->get('/admin/convois/vehicules?boitier=avec')->assertDontSee('1234 AB 01');

    $this->from('/admin/convois/vehicules?boitier=sans')->post(route('admin.convoys.vehicles.tracker', $vehicle), ['tracker_id' => ' TRK-42 ', '_action' => 'boitier-'.$vehicle->uuid])
        ->assertRedirect('/admin/convois/vehicules?boitier=sans')->assertSessionHas('success', 'Boîtier TRK-42 attribué au véhicule 1234 AB 01.');
    expect($vehicle->fresh()->tracker_id)->toBe('TRK-42');

    $this->post(route('admin.convoys.vehicles.tracker', $vehicle), ['tracker_id' => 'TRK-PRIS'])->assertSessionHasErrors(['tracker_id' => 'Ce boîtier est déjà attribué à un autre véhicule.']);
    $this->post(route('admin.convoys.vehicles.tracker', $vehicle), ['tracker_id' => 'boîtier n°1'])->assertSessionHasErrors('tracker_id');
    expect($vehicle->fresh()->tracker_id)->toBe('TRK-42');

    $this->post(route('admin.convoys.vehicles.tracker', $vehicle), ['tracker_id' => ''])->assertSessionHas('success', 'Boîtier retiré du véhicule 1234 AB 01. Ses positions ne sont plus reçues.');
    expect($vehicle->fresh()->tracker_id)->toBeNull()
        ->and(ActivityLog::query()->where('action', 'vehicle.tracker_assigned')->count())->toBe(2)
        ->and(ActivityLog::query()->where('changes', 'like', '%TRK-42%')->exists())->toBeFalse();
});

test('un superviseur crée et modifie un point de contrôle', function () {
    actingFleetSupervisor();

    $this->post(route('admin.convoys.checkpoints.store'), ['name' => 'Poste nord', 'kind' => 'control_post', 'lat' => '7,6895', 'lng' => '-5,0303', 'radius_m' => 300])
        ->assertRedirect(route('admin.convoys.checkpoints.index'))->assertSessionHas('success');
    $checkpoint = Checkpoint::sole();
    expect($checkpoint->kind)->toBe(CheckpointKind::ControlPost)->and((float) $checkpoint->lat)->toBe(7.6895);

    $this->post(route('admin.convoys.checkpoints.store'), ['name' => '', 'kind' => 'lune', 'lat' => '95', 'lng' => '-5', 'radius_m' => 5])
        ->assertSessionHasErrors(['name', 'kind', 'lat', 'radius_m']);

    adminConvoy(ConvoyStatus::EnRoute, [], ['destination_checkpoint_id' => $checkpoint->id]);
    $this->get('/admin/convois/points-de-controle')->assertOk()->assertSee(['Poste nord', 'Poste de contrôle', '300 m', '1 convoi en cours']);
    $this->get(route('admin.convoys.checkpoints.edit', $checkpoint))->assertOk()->assertSee('1 convoi en cours a cette zone pour destination');

    $this->put(route('admin.convoys.checkpoints.update', $checkpoint), ['name' => 'Poste nord', 'kind' => 'control_post', 'lat' => '7.6895', 'lng' => '-5.0303', 'radius_m' => 800])
        ->assertRedirect(route('admin.convoys.checkpoints.index'));
    expect($checkpoint->fresh()->radius_m)->toBe(800)
        ->and(ActivityLog::query()->where('action', 'checkpoint.updated')->sole()->changes)->toBe(['fields' => ['radius_m']]);
});

test('le jeton d’un client de télématique n’est montré qu’une fois, jamais gardé en clair', function () {
    actingFleetSupervisor();

    $this->get('/admin/convois/telematique/nouveau')->assertRedirect(route('password.confirm'));
    $this->session(['auth.password_confirmed_at' => time()]);
    $this->get('/admin/convois/telematique/nouveau')->assertOk();

    $response = $this->post(route('admin.convoys.telemetry.store'), ['name' => 'Prestataire GPS'])->assertOk()
        ->assertSee('il ne sera plus jamais affiché');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    preg_match('/id="jeton" type="text" readonly value="([A-Za-z0-9]{64})"/', $response->getContent(), $match);
    $token = $match[1];
    $client = ApiClient::sole();

    expect($client->token_hash)->toBe(ApiClient::hashToken($token))
        ->and($client->is_active)->toBeTrue()
        ->and(json_encode(session()->all()))->not->toContain($token)
        ->and(ActivityLog::query()->where('action', 'api_client.created')->sole()->changes)->not->toContain($token);

    $this->get('/admin/convois/telematique')->assertOk()->assertSee(['Prestataire GPS', 'Actif'])->assertDontSee($token);

    $this->post(route('admin.convoys.telemetry.deactivate', $client))->assertRedirect(route('admin.convoys.telemetry.index'))->assertSessionHas('success');
    expect($client->fresh()->is_active)->toBeFalse()
        ->and(ApiClient::findActive($token, $client->kind))->toBeNull();
    $this->post(route('admin.convoys.telemetry.deactivate', $client))->assertSessionHas('info');

    $this->post(route('admin.convoys.telemetry.store'), ['name' => ''])->assertSessionHasErrors('name');
});

test('la recherche par référence mène à la fiche du convoi', function () {
    $convoy = adminConvoy(data: ['reference' => 'CV-0042']);
    actingFleetSupervisor();

    $this->get('/admin/recherche?q=CV-0042')->assertOk()->assertSeeHtml('href="'.route('admin.convoys.show', $convoy).'"');
});

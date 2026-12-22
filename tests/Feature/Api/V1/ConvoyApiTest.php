<?php

use App\Enums\ConvoyEventType;
use App\Enums\ConvoyStatus;
use App\Enums\DutStatus;
use App\Enums\OrganizationRole;
use App\Models\ActivityLog;
use App\Models\ApiClient;
use App\Models\Checkpoint;
use App\Models\Convoy;
use App\Models\ConvoyEvent;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePosition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    asShipper($this->owner);
    $this->key = fn () => ['Idempotency-Key' => (string) Str::uuid()];
});

test('tous les points d’accès du chargeur refusent un invité', function (string $method, string $path) {
    $this->flushHeaders();
    app('auth')->forgetGuards();
    $path = str_replace('{convoy}', convoyWith($this->organization, [])->uuid, $path);

    $this->json($method, '/api/v1'.$path)->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
})->with([
    ['GET', '/convoys'], ['POST', '/convoys'], ['GET', '/convoys/{convoy}'], ['POST', '/convoys/{convoy}/depart'], ['POST', '/convoys/{convoy}/arrive'],
    ['POST', '/convoys/{convoy}/cancel'], ['GET', '/convoys/{convoy}/positions'], ['POST', '/convoys/{convoy}/share'], ['GET', '/vehicles'], ['POST', '/vehicles'], ['GET', '/checkpoints'],
]);

test('un convoi d’une autre structure n’existe pas, quel que soit le point d’accès', function () {
    $convoy = convoyWith(Organization::factory()->verified()->create(), []);
    $base = "/api/v1/convoys/{$convoy->uuid}";

    foreach ([
        fn () => $this->getJson($base), fn () => $this->postJson("{$base}/depart"), fn () => $this->postJson("{$base}/arrive"),
        fn () => $this->postJson("{$base}/cancel"), fn () => $this->getJson("{$base}/positions?since=faux"), fn () => $this->postJson("{$base}/share"),
    ] as $call) {
        $call()->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    $this->getJson('/api/v1/convoys')->assertOk()->assertJsonCount(0, 'data');
    expect($convoy->fresh()->status)->toBe(ConvoyStatus::Planned);
});

test('créer un convoi : idempotence, validation par véhicule, détail', function () {
    $truck = trackedVehicle($this->organization, '1234 AB 01');
    $dut = dutFor($truck);
    $zone = Checkpoint::factory()->create(['name' => 'Bouaké']);
    $body = ['origin' => 'Abidjan', 'destination' => 'Bouaké', 'destination_checkpoint_uuid' => $zone->uuid, 'vehicles' => [['vehicle_uuid' => $truck->uuid, 'dut_uuid' => $dut->uuid]], 'status' => 'arrived'];

    $this->postJson('/api/v1/convoys', $body)->assertStatus(400)->assertJsonPath('code', 'idempotency.key_required');
    $this->postJson('/api/v1/convoys', ['origin' => 'Abidjan', 'vehicles' => [['vehicle_uuid' => (string) Str::uuid()]]], ($this->key)())
        ->assertUnprocessable()->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors(['destination']);

    $key = ($this->key)();
    $first = $this->postJson('/api/v1/convoys', $body, $key)->assertCreated()
        ->assertJsonPath('data.status', 'planned')->assertJsonPath('data.destination_zone', ['uuid' => $zone->uuid, 'name' => 'Bouaké'])
        ->assertJsonPath('data.vehicles.0', ['uuid' => $truck->uuid, 'plate' => '1234 AB 01', 'type' => 'container_carrier', 'tracked' => true,
            'dut' => ['uuid' => $dut->uuid, 'reference' => $dut->reference], 'arrived_at' => null, 'last_position' => null])
        ->assertJsonPath('data.progress', null)->assertJsonPath('data.vehicles_count', 1)
        ->assertJsonPath('data.actions', ['can_depart' => true, 'can_arrive' => false, 'can_cancel' => true, 'can_share' => true])
        ->assertJsonMissingPath('data.id')->assertJsonMissingPath('data.vehicles.0.tracker_id')->json();
    expect($this->postJson('/api/v1/convoys', $body, $key)->assertCreated()->assertHeader('Idempotency-Replayed', 'true')->json())->toBe($first)
        ->and(Convoy::query()->count())->toBe(1)
        ->and(ActivityLog::query()->where('action', 'convoy.created')->sole()->channel->value)->toBe('api');

    $this->postJson('/api/v1/convoys', $body, ($this->key)())->assertUnprocessable()->assertJsonValidationErrors(['vehicles.0.vehicle_uuid']);
    $this->getJson('/api/v1/dut/'.$dut->uuid)->assertJsonPath('data.convoy.uuid', $first['data']['uuid']);
});

test('un simple agent consulte sans créer ni suivre ; X-Organization est contrôlé', function () {
    $truck = trackedVehicle($this->organization, '1234 AB 01');
    $convoy = convoyWith($this->organization, [[$truck]]);
    asShipper(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());

    $this->getJson("/api/v1/convoys/{$convoy->uuid}")->assertOk()->assertJsonPath('data.actions', ['can_depart' => false, 'can_arrive' => false, 'can_cancel' => false, 'can_share' => false]);
    $this->postJson('/api/v1/convoys', ['origin' => 'A', 'destination' => 'B', 'vehicles' => [['vehicle_uuid' => $truck->uuid]]], ($this->key)())->assertForbidden();
    foreach (['depart', 'cancel', 'share'] as $action) {
        $this->postJson("/api/v1/convoys/{$convoy->uuid}/{$action}")->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    }
    $this->postJson('/api/v1/vehicles', ['plate' => 'AA 11'])->assertForbidden();

    $this->getJson('/api/v1/convoys', ['X-Organization' => (string) Str::uuid()])->assertConflict()->assertJsonPath('code', 'organization.not_active');
});

test('départ, arrivée et annulation : 409 si c’est déjà fait', function () {
    $truck = trackedVehicle($this->organization, '1234 AB 01');
    $dut = dutFor($truck);
    $url = '/api/v1/convoys/'.convoyWith($this->organization, [[$truck, $dut]])->uuid;

    $this->postJson("{$url}/arrive")->assertConflict()->assertJsonPath('code', 'convoy.invalid_transition');
    $this->postJson("{$url}/depart")->assertOk()->assertJsonPath('data.status', 'en_route')->assertJsonPath('data.actions.can_arrive', true);
    expect($dut->fresh()->status)->toBe(DutStatus::InTransit);
    $this->postJson("{$url}/depart")->assertConflict()->assertJsonPath('code', 'convoy.invalid_transition');
    $this->postJson("{$url}/cancel")->assertConflict();
    $this->postJson("{$url}/arrive")->assertOk()->assertJsonPath('data.status', 'arrived')->assertJsonPath('data.events.0.type', 'arrived');
    expect($dut->fresh()->status)->toBe(DutStatus::Delivered);
    $this->postJson("{$url}/share")->assertConflict()->assertJsonPath('code', 'convoy.not_shareable');

    $other = '/api/v1/convoys/'.convoyWith($this->organization, [[trackedVehicle($this->organization, '2222 BB 01')]])->uuid;
    $this->postJson("{$other}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
});

test('liste par curseur : filtres, recherche et nombre de requêtes', function () {
    foreach ([ConvoyStatus::Planned, ConvoyStatus::EnRoute, ConvoyStatus::Arrived] as $i => $status) {
        Convoy::factory()->for($this->organization)->status($status)->create(['destination' => $i === 2 ? 'Korhogo' : 'Bouaké', 'created_at' => now()->addMinutes($i)]);
    }
    Convoy::factory()->create();
    $statuses = fn (string $query) => collect($this->getJson('/api/v1/convoys?'.$query)->assertOk()->json('data'))->pluck('status')->implode(',');

    expect($statuses(''))->toBe('arrived,en_route,planned')->and($statuses('sort=created_at'))->toBe('planned,en_route,arrived')
        ->and($statuses('filter[status]=planned,arrived'))->toBe('arrived,planned')->and($statuses('filter[q]=korhogo'))->toBe('arrived');

    $page = $this->getJson('/api/v1/convoys?page[size]=2')->assertOk()->assertJsonCount(2, 'data')->json();
    expect($page['meta']['next_cursor'])->not->toBeNull();
    $this->getJson('/api/v1/convoys?page[size]=2&page[cursor]='.$page['meta']['next_cursor'])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'planned');

    foreach (['filter[status]=moving', 'sort=reference', 'page[size]=101', 'page[cursor]=faux'] as $bad) {
        $this->getJson('/api/v1/convoys?'.$bad)->assertUnprocessable();
    }

    asShipper($this->owner->fresh());
    DB::enableQueryLog();
    $this->getJson('/api/v1/convoys')->assertOk();
    $few = count(DB::getQueryLog());
    Convoy::factory()->count(5)->for($this->organization)->create();
    asShipper($this->owner->fresh());
    DB::flushQueryLog();
    $this->getJson('/api/v1/convoys')->assertOk()->assertJsonCount(8, 'data');
    expect(count(DB::getQueryLog()))->toBe($few);
});

test('positions depuis une date, par véhicule, sans les points d’un autre convoi', function () {
    config(['portail.convoys.positions_per_page' => 3]);
    $truck = trackedVehicle($this->organization, '1234 AB 01');
    $convoy = convoyWith($this->organization, [[$truck]], ['status' => ConvoyStatus::EnRoute, 'created_at' => now()->subHours(3)]);
    $at = now()->subHours(2)->startOfSecond();
    VehiclePosition::factory()->for($truck)->create(['recorded_at' => now()->subHours(4)]); // avant le convoi
    foreach (range(0, 4) as $i) {
        VehiclePosition::factory()->for($truck)->create(['recorded_at' => $at->copy()->addMinutes($i), 'lat' => 6 + $i / 100]);
    }
    $url = "/api/v1/convoys/{$convoy->uuid}/positions";

    $first = $this->getJson($url)->assertOk()->assertJsonPath('meta.has_more', true)->assertJsonPath('data.0.vehicle', ['uuid' => $truck->uuid, 'plate' => '1234 AB 01'])
        ->assertJsonCount(3, 'data.0.positions')->json();
    $this->getJson($url.'?since='.urlencode($first['meta']['until']))->assertOk()->assertJsonPath('meta.has_more', false)->assertJsonCount(2, 'data.0.positions')
        ->assertJsonPath('meta.until', $at->copy()->addMinutes(4)->toIso8601String());
    $this->getJson($url.'?since='.urlencode($at->copy()->addMinutes(4)->toIso8601String()))->assertOk()->assertJsonCount(0, 'data');
    $this->getJson($url.'?since=hier')->assertUnprocessable()->assertJsonValidationErrors('since');

    $this->getJson("/api/v1/convoys/{$convoy->uuid}")->assertOk()->assertJsonPath('data.vehicles.0.last_position.recorded_at', $at->copy()->addMinutes(4)->toIso8601String());
});

test('détail : points de passage franchis et derniers événements', function () {
    $zone = Checkpoint::factory()->create(['name' => 'Yamoussoukro']);
    $convoy = convoyWith($this->organization, [], ['status' => ConvoyStatus::Stopped]);
    $passedAt = now()->subHour()->startOfSecond();
    ConvoyEvent::factory()->for($convoy)->create(['type' => ConvoyEventType::CheckpointPassed, 'checkpoint_id' => $zone->id, 'occurred_at' => $passedAt]);
    ConvoyEvent::factory()->for($convoy)->create(['type' => ConvoyEventType::LongStop, 'checkpoint_id' => $zone->id, 'data' => ['minutes' => 42], 'occurred_at' => now()]);

    $this->getJson("/api/v1/convoys/{$convoy->uuid}")->assertOk()
        ->assertJsonPath('data.checkpoints', [['uuid' => $zone->uuid, 'name' => 'Yamoussoukro', 'kind' => 'city', 'passed_at' => $passedAt->toIso8601String()]])
        ->assertJsonPath('data.events.0.type', 'long_stop')->assertJsonPath('data.events.0.minutes', 42)->assertJsonPath('data.events.1.minutes', null);
});

test('partage : lien renvoyé, puis suivi public sans immatriculation', function () {
    $truck = trackedVehicle($this->organization, '1234 AB 01');
    $convoy = convoyWith($this->organization, [[$truck]], ['status' => ConvoyStatus::EnRoute, 'created_at' => now()->subHour()]);
    VehiclePosition::factory()->for($truck)->create(['recorded_at' => now()->subMinutes(5), 'lat' => 6.5, 'lng' => -5]);

    $link = $this->postJson("/api/v1/convoys/{$convoy->uuid}/share")->assertOk()->json('data');
    expect($link['url'])->toEndWith('/suivi/'.$link['token']);

    $this->flushHeaders();
    app('auth')->forgetGuards();
    $public = $this->getJson('/api/v1/track/'.$link['token'])->assertOk()->assertJsonPath('data.reference', $convoy->reference)
        ->assertJsonPath('data.status', 'en_route')->assertJsonPath('data.positions.0.lat', 6.5)->json();
    expect(json_encode($public))->not->toContain('AB 01')->not->toContain($this->organization->legal_name);

    $this->getJson('/api/v1/track/'.str_replace($convoy->uuid, (string) Str::uuid(), $link['token']))->assertNotFound();
    $this->getJson('/api/v1/track/inconnu')->assertNotFound();
});

test('véhicules : liste, création, boîtier ignoré, immatriculation unique dans la structure', function () {
    $this->postJson('/api/v1/vehicles', ['plate' => ' 1234 ab 01', 'type' => 'flatbed', 'tracker_id' => 'VOLE'])->assertCreated()
        ->assertJsonPath('data.plate', '1234 AB 01')->assertJsonPath('data.tracked', false)->assertJsonPath('data.type_label', 'Plateau')->assertJsonPath('data.active_convoy', null);
    expect(Vehicle::query()->sole()->tracker_id)->toBeNull();
    $this->postJson('/api/v1/vehicles', ['plate' => '1234-AB-01'])->assertUnprocessable()->assertJsonValidationErrors('plate');
    $this->postJson('/api/v1/vehicles', ['plate' => 'é!', 'type' => 'fusée'])->assertUnprocessable()->assertJsonValidationErrors(['plate', 'type']);

    $convoy = convoyWith($this->organization, [[Vehicle::query()->sole()]]);
    Vehicle::factory()->create(['plate' => '1234 AB 01']); // autre structure
    $this->getJson('/api/v1/vehicles?filter[q]=1234ab')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.active_convoy', ['uuid' => $convoy->uuid, 'reference' => $convoy->reference]);

    Checkpoint::factory()->create(['name' => 'Bouaké']);
    $this->getJson('/api/v1/checkpoints')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Bouaké');
});

test('ingestion GPS : jeton de client de télématique, lot validé en entier, traitement du convoi', function () {
    $this->flushHeaders();
    app('auth')->forgetGuards();
    ApiClient::factory()->withToken('jeton-de-test')->create();
    ApiClient::factory()->withToken('jeton-inactif')->create(['is_active' => false]);
    $truck = trackedVehicle($this->organization, '1234 AB 01');
    $convoy = convoyWith($this->organization, [[$truck]], ['created_at' => now()->subHour()]);
    $body = ['positions' => [gpsPoint($truck, 6.0, -4.5, 50, now()->subMinutes(5))]];

    $this->postJson('/api/v1/telemetry/positions', $body)->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
    $this->postJson('/api/v1/telemetry/positions', $body, ['Authorization' => 'Bearer jeton-inactif'])->assertUnauthorized();
    $this->withToken($this->owner->createToken('Test', ['shipper'])->plainTextToken)->postJson('/api/v1/telemetry/positions', $body)->assertUnauthorized();

    $this->withToken('jeton-de-test');
    $this->postJson('/api/v1/telemetry/positions', ['positions' => [[...$body['positions'][0], 'lat' => 91]]])->assertUnprocessable()->assertJsonValidationErrors('positions.0.lat');
    $this->postJson('/api/v1/telemetry/positions', ['positions' => []])->assertUnprocessable();
    $this->postJson('/api/v1/telemetry/positions', $body)->assertStatus(202)->assertJson(['data' => ['accepted' => 1, 'ignored' => 0]]);
    $this->postJson('/api/v1/telemetry/positions', $body)->assertStatus(202)->assertJson(['data' => ['accepted' => 0, 'ignored' => 1]]);
    expect($convoy->fresh()->status)->toBe(ConvoyStatus::EnRoute);

    Setting::put('maintenance', ['enabled' => true]);
    $this->postJson('/api/v1/telemetry/positions', $body)->assertStatus(202);

    config(['portail.convoys.telemetry_requests_per_minute' => 1]);
    $this->postJson('/api/v1/telemetry/positions', $body)->assertStatus(429)->assertJsonPath('code', 'rate_limited');
});

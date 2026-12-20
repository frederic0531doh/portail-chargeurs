<?php

use App\Actions\Convoy\AcknowledgeConvoyAlert;
use App\Actions\Convoy\ArriveConvoy;
use App\Actions\Convoy\AssignVehicleTracker;
use App\Actions\Convoy\CancelConvoy;
use App\Actions\Convoy\CreateConvoy;
use App\Actions\Convoy\CreateTelemetryClient;
use App\Actions\Convoy\CreateVehicle;
use App\Actions\Convoy\DepartConvoy;
use App\Actions\Convoy\IngestPositions;
use App\Actions\Convoy\ShareConvoy;
use App\Enums\CheckpointKind;
use App\Enums\ConvoyEventType;
use App\Enums\ConvoyStatus;
use App\Enums\DutStatus;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\ActivityLog;
use App\Models\ApiClient;
use App\Models\Checkpoint;
use App\Models\ConvoyEvent;
use App\Models\Device;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePosition;
use App\Notifications\Convoy\ConvoyUpdated;
use App\Services\Push\PushSender;
use App\Support\Convoy\ConvoyShareLink;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->client = ApiClient::factory()->create();
    $this->ingest = fn (array ...$points) => app(IngestPositions::class)->handle($this->client, ['positions' => $points]);
    $this->yamoussoukro = Checkpoint::factory()->create(['name' => 'Yamoussoukro', 'lat' => 6.8276, 'lng' => -5.2893, 'radius_m' => 2000, 'kind' => CheckpointKind::City]);
    $this->bouake = Checkpoint::factory()->create(['name' => 'Bouaké', 'lat' => 7.6900, 'lng' => -5.0300, 'radius_m' => 3000, 'kind' => CheckpointKind::City]);
});

test('créer un convoi : véhicules et DUT de la structure, un seul convoi en cours à la fois', function () {
    $truck = trackedVehicle($this->organization, '1234 AB 01');
    $dut = dutFor($truck);
    $data = fn (array $lines) => ['origin' => 'Abidjan', 'destination' => 'Bouaké', 'eta' => '2026-12-22T17:40', 'destination_checkpoint_uuid' => $this->bouake->uuid, 'vehicles' => $lines];

    $convoy = app(CreateConvoy::class)->handle($this->organization, $this->owner, $data([['vehicle_uuid' => $truck->uuid, 'dut_uuid' => $dut->uuid]]));
    expect($convoy)->status->toBe(ConvoyStatus::Planned)->reference->toStartWith('CV-')->destination_checkpoint_id->toBe($this->bouake->id)
        ->and($convoy->eta->toIso8601String())->toBe('2026-12-22T17:40:00+00:00')
        ->and($dut->fresh()->convoy_id)->toBe($convoy->id)
        ->and(ActivityLog::query()->where('action', 'convoy.created')->sole()->changes)->toBe(['vehicles' => 1]);

    $other = Vehicle::factory()->create(['plate' => '9999 ZZ 01']);
    $mismatch = Vehicle::factory()->for($this->organization)->create(['plate' => '5555 CC 01']);
    $cases = [
        [['vehicle_uuid' => $truck->uuid]], // déjà dans un convoi en cours
        [['vehicle_uuid' => $other->uuid]], // autre structure
        [['vehicle_uuid' => $mismatch->uuid, 'dut_uuid' => dutFor($truck)->uuid]], // immatriculation différente
        [['vehicle_uuid' => $mismatch->uuid, 'dut_uuid' => dutAt(DutStatus::Draft, $this->organization, ['tractor_plate' => '5555 CC 01'])->uuid]],
        [['vehicle_uuid' => $mismatch->uuid, 'dut_uuid' => $dut->uuid]], // déjà dans un convoi en cours
    ];

    foreach ($cases as $i => $lines) {
        expect(fn () => app(CreateConvoy::class)->handle($this->organization, $this->owner, $data($lines)))
            ->toThrow(ValidationException::class, null, "cas {$i}");
    }

    $agent = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    expect(fn () => app(CreateConvoy::class)->handle($this->organization, $agent, $data([['vehicle_uuid' => $mismatch->uuid]])))->toThrow(AuthorizationException::class);

    $this->organization->forceFill(['verification_status' => VerificationStatus::Pending])->save();
    expect(fn () => app(CreateConvoy::class)->handle($this->organization, $this->owner->fresh(), $data([['vehicle_uuid' => $mismatch->uuid]])))->toThrow(AuthorizationException::class);
});

test('départ et arrivée par le chargeur entraînent les DUT ; une seconde fois : 409', function () {
    $truck = trackedVehicle($this->organization, '1234 AB 01');
    $dut = dutFor($truck);
    $convoy = convoyWith($this->organization, [[$truck, $dut]]);

    app(DepartConvoy::class)->handle($convoy, $this->owner);
    expect($convoy->fresh())->status->toBe(ConvoyStatus::EnRoute)->departed_at->not->toBeNull()
        ->and($dut->fresh()->status)->toBe(DutStatus::InTransit);
    expect(fn () => app(DepartConvoy::class)->handle($convoy, $this->owner))->toThrow(InvalidTransition::class);
    expect(fn () => app(CancelConvoy::class)->handle($convoy, $this->owner))->toThrow(InvalidTransition::class);

    app(ArriveConvoy::class)->handle($convoy, $this->owner);
    expect($convoy->fresh())->status->toBe(ConvoyStatus::Arrived)->arrived_at->not->toBeNull()
        ->and($dut->fresh()->status)->toBe(DutStatus::Delivered)
        ->and($convoy->events()->sole()->type)->toBe(ConvoyEventType::Arrived);
    expect(fn () => app(ArriveConvoy::class)->handle($convoy, $this->owner))->toThrow(InvalidTransition::class);
});

test('un DUT déjà parti n’empêche pas le départ du convoi ; annuler détache les DUT', function () {
    $truck = trackedVehicle($this->organization, '1234 AB 01');
    $dut = dutFor($truck, DutStatus::InTransit);
    app(DepartConvoy::class)->handle(convoyWith($this->organization, [[$truck, $dut]]), null);
    expect($dut->fresh()->status)->toBe(DutStatus::InTransit);

    $second = trackedVehicle($this->organization, '2222 BB 01');
    $secondDut = dutFor($second);
    $convoy = convoyWith($this->organization, [[$second, $secondDut]]);
    $agent = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    expect(fn () => app(CancelConvoy::class)->handle($convoy, $agent))->toThrow(AuthorizationException::class);

    app(CancelConvoy::class)->handle($convoy, $this->owner);
    expect($convoy->fresh()->status)->toBe(ConvoyStatus::Cancelled)->and($secondDut->fresh())->convoy_id->toBeNull()->status->toBe(DutStatus::Issued);
});

test('suivi GPS : départ au premier point, point de passage, arrêt prolongé, reprise, arrivée dans la zone', function () {
    Notification::fake();
    $start = now()->subHours(6)->startOfMinute();
    $truck = trackedVehicle($this->organization, '1234 AB 01');
    $dut = dutFor($truck);
    $convoy = convoyWith($this->organization, [[$truck, $dut]], ['destination_checkpoint_id' => $this->bouake->id, 'created_at' => $start->copy()->subMinute()]);

    expect(($this->ingest)(gpsPoint($truck, 5.3600, -4.0083, 60, $start)))->toBe(['accepted' => 1, 'ignored' => 0]);
    expect($convoy->fresh())->status->toBe(ConvoyStatus::EnRoute)->departed_at->toEqual($start)->last_position_at->toEqual($start)
        ->and($dut->fresh()->status)->toBe(DutStatus::InTransit);

    // Yamoussoukro deux fois : un seul passage ; puis 35 minutes à l'arrêt.
    ($this->ingest)(
        gpsPoint($truck, 6.8270, -5.2890, 50, $start->copy()->addHours(2)),
        gpsPoint($truck, 6.8275, -5.2891, 0, $start->copy()->addHours(2)->addMinutes(5)),
        gpsPoint($truck, 6.8275, -5.2891, 0, $start->copy()->addHours(2)->addMinutes(40)),
    );
    $events = $convoy->events()->orderBy('id')->get();
    expect($events->pluck('type')->all())->toBe([ConvoyEventType::CheckpointPassed, ConvoyEventType::LongStop])
        ->and($events[0]->checkpoint_id)->toBe($this->yamoussoukro->id)
        ->and($events[1])->checkpoint_id->toBe($this->yamoussoukro->id)->data->toMatchArray(['vehicle' => $truck->uuid, 'minutes' => 35])
        ->and($convoy->fresh()->status)->toBe(ConvoyStatus::Stopped);

    // Toujours arrêté : pas de seconde alerte ; puis reprise.
    ($this->ingest)(gpsPoint($truck, 6.8275, -5.2891, 0, $start->copy()->addHours(3)));
    expect($convoy->events()->where('type', ConvoyEventType::LongStop)->count())->toBe(1);
    ($this->ingest)(gpsPoint($truck, 7.1000, -5.2000, 70, $start->copy()->addHours(3)->addMinutes(30)));
    expect($convoy->fresh()->status)->toBe(ConvoyStatus::EnRoute);

    ($this->ingest)(gpsPoint($truck, 7.6905, -5.0310, 20, $start->copy()->addHours(5)));
    $convoy->refresh();
    expect($convoy)->status->toBe(ConvoyStatus::Arrived)->arrived_at->toEqual($start->copy()->addHours(5))
        ->and($dut->fresh()->status)->toBe(DutStatus::Delivered)
        ->and($convoy->events()->latest('id')->first()->type)->toBe(ConvoyEventType::Arrived);

    $sent = Notification::sent($this->owner, ConvoyUpdated::class)->pluck('event')->all();
    expect($sent)->toBe(['departed', 'checkpoint_passed', 'long_stop', 'arrived']);

    // Après l'arrivée, les points du camion ne sont plus stockés.
    expect(($this->ingest)(gpsPoint($truck, 7.70, -5.03, 0, $start->copy()->addHours(5)->addMinutes(1))))->toBe(['accepted' => 0, 'ignored' => 1]);
});

test('arrivée automatique seulement quand tous les véhicules suivis sont dans la zone', function () {
    $this->freezeSecond();
    $first = trackedVehicle($this->organization, '1111 AA 01');
    $second = trackedVehicle($this->organization, '2222 BB 01');
    $untracked = Vehicle::factory()->for($this->organization)->create();
    $convoy = convoyWith($this->organization, [[$first], [$second], [$untracked]], ['destination_checkpoint_id' => $this->bouake->id, 'created_at' => now()->subHours(2)]);

    ($this->ingest)(gpsPoint($first, 7.69, -5.03, 10, now()->subHour()), gpsPoint($second, 7.0, -5.1, 60, now()->subHour()));
    expect($convoy->fresh()->status)->toBe(ConvoyStatus::EnRoute);

    ($this->ingest)(gpsPoint($second, 7.6901, -5.0301, 10, now()->subMinutes(10)));
    expect($convoy->fresh())->status->toBe(ConvoyStatus::Arrived)->arrived_at->toEqual(now()->subMinutes(10)->startOfSecond());
});

test('ingestion : seuls les points d’un convoi en cours, datés après sa création, sont stockés, une seule fois', function () {
    $truck = trackedVehicle($this->organization, '1234 AB 01');
    $idle = trackedVehicle($this->organization, '5678 CD 01'); // hors convoi
    convoyWith($this->organization, [[$truck]], ['created_at' => now()->subHour()]);
    $point = gpsPoint($truck, 5.36, -4.00, 40, now()->subMinutes(30));

    expect(($this->ingest)(
        $point, $point, // doublon dans le lot
        gpsPoint($truck, 5.36, -4.00, 40, now()->subHours(2)), // avant la création du convoi
        gpsPoint($truck, 5.36, -4.00, 40, now()->addMinutes(10)), // trop loin dans le futur
        gpsPoint($idle, 5.36, -4.00, 40, now()->subMinutes(30)),
        ['tracker_id' => 'INCONNU', 'lat' => 5.36, 'lng' => -4.0, 'recorded_at' => now()->format(DATE_ATOM)],
    ))->toBe(['accepted' => 1, 'ignored' => 5]);
    expect(($this->ingest)($point))->toBe(['accepted' => 0, 'ignored' => 1])
        ->and(VehiclePosition::query()->count())->toBe(1);

    expect(fn () => ($this->ingest)(['tracker_id' => 'X', 'lat' => 95, 'lng' => 0, 'recorded_at' => '2026-12-20 10:00']))->toThrow(ValidationException::class);
});

test('sans vitesse transmise, l’arrêt se lit au déplacement ; le seuil vient des paramètres', function () {
    Setting::put('long_stop_minutes', 10);
    $truck = trackedVehicle($this->organization, '1234 AB 01');
    $convoy = convoyWith($this->organization, [[$truck]], ['created_at' => now()->subHours(2)]);
    $at = now()->subHour();

    ($this->ingest)(gpsPoint($truck, 6.0, -4.5, null, $at), gpsPoint($truck, 6.0001, -4.5001, null, $at->copy()->addMinutes(6)));
    expect($convoy->fresh()->status)->toBe(ConvoyStatus::EnRoute);
    ($this->ingest)(gpsPoint($truck, 6.0002, -4.5, null, $at->copy()->addMinutes(17)));
    expect($convoy->fresh()->status)->toBe(ConvoyStatus::Stopped)
        ->and($convoy->events()->sole())->type->toBe(ConvoyEventType::LongStop)->checkpoint_id->toBeNull();
});

test('notifications : push aux membres actifs, sans e-mail pour un point de passage', function () {
    $device = Device::factory()->for($this->owner)->create();
    $truck = trackedVehicle($this->organization, '1234 AB 01');
    convoyWith($this->organization, [[$truck]], ['created_at' => now()->subHours(2)]);

    ($this->ingest)(gpsPoint($truck, 6.8276, -5.2893, 50, now()->subHour()));

    $pushes = collect(app(PushSender::class)->sent);
    expect($pushes->pluck('message.data.event')->all())->toBe(['departed', 'checkpoint_passed'])
        ->and($pushes->first()['tokens'])->toBe([$device->push_token])
        ->and($pushes->last()['message']->body)->toContain('Yamoussoukro');
    expect((new ConvoyUpdated($truck->convoys()->first(), 'checkpoint_passed', 'Yamoussoukro'))->via($this->owner))->not->toContain('mail');
});

test('alertes : acquittées une fois, par un agent du suivi', function () {
    $convoy = convoyWith($this->organization, [], ['status' => ConvoyStatus::Stopped]);
    $alert = ConvoyEvent::factory()->for($convoy)->create(['type' => ConvoyEventType::LongStop]);
    $passage = ConvoyEvent::factory()->for($convoy)->create(['type' => ConvoyEventType::CheckpointPassed]);
    $supervisor = User::factory()->staff(StaffRole::FleetSupervisor)->create();

    expect(ConvoyEvent::query()->pendingAlerts()->pluck('id')->all())->toBe([$alert->id]);
    expect(fn () => app(AcknowledgeConvoyAlert::class)->handle($alert, User::factory()->staff(StaffRole::DutOfficer)->create()))->toThrow(AuthorizationException::class);
    expect(fn () => app(AcknowledgeConvoyAlert::class)->handle($alert, $this->owner))->toThrow(AuthorizationException::class);

    app(AcknowledgeConvoyAlert::class)->handle($alert, $supervisor);
    expect($alert->fresh())->acknowledged_by->toBe($supervisor->id)->acknowledged_at->not->toBeNull()
        ->and(ConvoyEvent::query()->pendingAlerts()->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'convoy_event.acknowledged')->sole()->changes['type'])->toBe('long_stop');
    expect(fn () => app(AcknowledgeConvoyAlert::class)->handle($alert, $supervisor))->toThrow(ActionRefused::class);
    expect(fn () => app(AcknowledgeConvoyAlert::class)->handle($passage, $supervisor))->toThrow(ActionRefused::class);
});

test('véhicules : créés par la structure, boîtier attribué par l’OIC seulement', function () {
    $vehicle = app(CreateVehicle::class)->handle($this->organization, $this->owner, ['plate' => ' 1234  ab 01 ', 'tracker_id' => 'VOLE']);
    expect($vehicle)->plate->toBe('1234 AB 01')->tracker_id->toBeNull();
    expect(fn () => app(CreateVehicle::class)->handle($this->organization, $this->owner, ['plate' => '1234-AB-01']))->toThrow(ValidationException::class);
    expect(fn () => app(CreateVehicle::class)->handle($this->organization, User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create(), ['plate' => 'AA 1']))
        ->toThrow(AuthorizationException::class);

    $supervisor = User::factory()->staff(StaffRole::FleetSupervisor)->create();
    expect(fn () => app(AssignVehicleTracker::class)->handle($vehicle, 'TRK-1', $this->owner))->toThrow(AuthorizationException::class);
    app(AssignVehicleTracker::class)->handle($vehicle, 'TRK-1', $supervisor);
    expect($vehicle->fresh()->tracker_id)->toBe('TRK-1')
        ->and(ActivityLog::query()->where('action', 'vehicle.tracker_assigned')->sole()->changes)->toBe(['tracked' => true]);

    $other = Vehicle::factory()->create();
    expect(fn () => app(AssignVehicleTracker::class)->handle($other, 'TRK-1', $supervisor))->toThrow(ValidationException::class);
});

test('lien de partage : signé, limité dans le temps, sans immatriculation ; refusé pour un convoi terminé', function () {
    $truck = trackedVehicle($this->organization, '1234 AB 01');
    $convoy = convoyWith($this->organization, [[$truck]], ['created_at' => now()->subHours(2)]);
    ($this->ingest)(gpsPoint($truck, 6.0, -4.5, 50, now()->subHour()));

    $link = app(ShareConvoy::class)->handle($convoy->fresh(), $this->owner);
    expect($link['url'])->toEndWith('/suivi/'.$link['token'])
        ->and(ActivityLog::query()->where('action', 'convoy.shared')->sole()->changes)->toHaveKey('expires_at')
        ->and(json_encode(ActivityLog::query()->where('action', 'convoy.shared')->sole()->changes))->not->toContain($link['token']);

    $view = ConvoyShareLink::find($link['token']);
    expect($view)->reference->toBe($convoy->reference)->status->toBe(ConvoyStatus::EnRoute)->vehicles_count->toBe(1)
        ->and($view['positions'])->toHaveCount(1)->and(json_encode($view))->not->toContain('AB 01');

    expect(ConvoyShareLink::find(substr($link['token'], 0, -1).(str_ends_with($link['token'], '0') ? '1' : '0')))->toBeNull();
    $this->travel(25)->hours();
    expect(ConvoyShareLink::find($link['token']))->toBeNull();

    app(ArriveConvoy::class)->handle($convoy, $this->owner);
    expect(fn () => app(ShareConvoy::class)->handle($convoy->fresh(), $this->owner))->toThrow(ActionRefused::class);
});

test('client de télématique : jeton rendu une fois, empreinte seule gardée ; purge GPS désactivée sans durée', function () {
    [$client, $token] = app(CreateTelemetryClient::class)->handle('Prestataire de test', null);
    expect($client->token_hash)->toBe(hash('sha256', $token))->and($client->is_active)->toBeTrue()
        ->and(json_encode(ActivityLog::query()->where('action', 'api_client.created')->sole()))->not->toContain($token);

    VehiclePosition::factory()->create(['recorded_at' => now()->subYears(2)]);
    expect((new VehiclePosition)->prunable()->count())->toBe(0);
    Setting::put('gps_retention_days', 90);
    expect((new VehiclePosition)->prunable()->count())->toBe(1);
});

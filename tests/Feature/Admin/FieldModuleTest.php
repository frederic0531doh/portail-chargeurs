<?php

use App\Enums\EscortMissionStatus;
use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Models\Convoy;
use App\Models\EscortMission;
use App\Models\FieldRequest;
use App\Models\Organization;
use App\Models\Parking;
use App\Models\ParkingStay;
use App\Models\User;
use App\Models\WarehouseLot;
use App\Notifications\Field\FieldRequestToReview;
use App\Notifications\Field\FieldRequestUpdated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Structure Exemple']);
    $this->member = User::factory()->inOrganization($this->organization, OrganizationRole::Owner)->create();
    $this->parking = Parking::factory()->create(['name' => 'Parc de Vridi', 'capacity' => 2, 'is_active' => true]);
});

function actingFieldOfficer(): User
{
    test()->actingAs($officer = confirmedAgent(StaffRole::FieldOfficer));

    return $officer;
}

function adminField(FieldRequestStatus $status = FieldRequestStatus::Submitted, FieldRequestType $type = FieldRequestType::Parking, array $data = []): FieldRequest
{
    return fieldRequestAt($status, test()->organization, $type, $data);
}

/** Demande confirmée par l'action, avec sa mission pour une escorte. */
function confirmedField(FieldRequestType $type, User $officer, array $data = []): FieldRequest
{
    $field = adminField(FieldRequestStatus::InReview, $type, ['assigned_to' => $officer->id, ...$data]);
    test()->post(route('admin.field.confirm', $field), ['_action' => 'confirm'])->assertRedirect();

    return $field->fresh();
}

/** @return list<string> références de la liste, dans l'ordre de la page */
function adminFieldList(string $url): array
{
    preg_match_all('/<th scope="row".*?>\s*<a[^>]*>((?:PARC|ERD|TRS|ESC)-[\w-]+)<\/a>/s', test()->get($url)->assertOk()->getContent(), $matches);

    return $matches[1];
}

test('seuls les agents de terrain et le super administrateur ouvrent les services de terrain', function (?StaffRole $role) {
    $field = adminField(FieldRequestStatus::InReview);
    $stay = ParkingStay::factory()->create(['parking_id' => $this->parking->id, 'field_request_id' => null]);
    $this->actingAs($role ? confirmedAgent($role) : $this->member);

    foreach (['/admin/terrain/parcs', '/admin/terrain/parcs/export', '/admin/terrain/parcs/sites', '/admin/terrain/parcs/sites/nouveau', route('admin.parking.sites.show', $this->parking),
        '/admin/terrain/entrepot', '/admin/terrain/entrepot/lots', '/admin/terrain/transit', '/admin/terrain/escorte', '/admin/terrain/escorte/planning', route('admin.field.show', $field)] as $page) {
        $this->get($page)->assertForbidden();
    }

    $this->post(route('admin.field.confirm', $field))->assertForbidden();
    $this->post(route('admin.field.reject', $field), ['reason' => 'Motif'])->assertForbidden();
    $this->post(route('admin.parking.sites.check-in', $this->parking), ['plate' => '1234 AB 01'])->assertForbidden();
    $this->post(route('admin.parking.stays.check-out', $stay))->assertForbidden();
    $this->post(route('admin.parking.sites.store'), ['name' => 'Parc', 'site' => 'abidjan_port'])->assertForbidden();

    expect($field->fresh()->status)->toBe(FieldRequestStatus::InReview)
        ->and($stay->fresh()->checked_out_at)->toBeNull();
})->with([...collect(StaffRole::cases())->reject(fn ($role) => in_array($role, [StaffRole::SuperAdmin, StaffRole::FieldOfficer], true))->mapWithKeys(fn ($role) => [$role->value => [$role]])->all(), 'chargeur' => [null]]);

test('chaque file montre les demandes envoyées de son service, à instruire d’abord, sans les brouillons', function () {
    adminField(FieldRequestStatus::Confirmed, data: ['reference' => 'PARC-CONFIRMEE', 'submitted_at' => now()->subDays(9)]);
    adminField(data: ['reference' => 'PARC-RECENTE', 'submitted_at' => now()->subDay()]);
    adminField(FieldRequestStatus::InReview, data: ['reference' => 'PARC-ANCIENNE', 'submitted_at' => now()->subDays(3)]);
    adminField(FieldRequestStatus::Draft, data: ['reference' => 'PARC-BROUILLON']);
    adminField(type: FieldRequestType::Transit, data: ['reference' => 'TRS-UN']);
    $this->actingAs(confirmedAgent(StaffRole::SuperAdmin));

    expect(adminFieldList('/admin/terrain/parcs'))->toBe(['PARC-ANCIENNE', 'PARC-RECENTE', 'PARC-CONFIRMEE'])
        ->and(adminFieldList('/admin/terrain/parcs?statut=confirmed'))->toBe(['PARC-CONFIRMEE'])
        ->and(adminFieldList('/admin/terrain/parcs?q=recente'))->toBe(['PARC-RECENTE'])
        ->and(adminFieldList('/admin/terrain/parcs?q=Structure&statut=draft'))->toHaveCount(3)
        ->and(adminFieldList('/admin/terrain/transit'))->toBe(['TRS-UN'])
        ->and(adminFieldList('/admin/terrain/entrepot'))->toBe([]);
    $this->get('/admin/terrain/parcs')->assertViewHas('counts', ['submitted' => 1, 'in_review' => 1, 'confirmed' => 1]);
    $this->get('/admin')->assertSeeHtml('href="'.route('admin.parking.index').'"')->assertSeeHtml('href="'.route('admin.escort.index').'"');
    $this->get(route('admin.search', ['q' => 'PARC-']))->assertSee('PARC-RECENTE')->assertDontSee('PARC-BROUILLON');
});

test('l’export CSV reprend la file filtrée', function () {
    adminField(type: FieldRequestType::BondedWarehouse, data: ['reference' => 'ERD-UN']);
    adminField(FieldRequestStatus::Rejected, FieldRequestType::BondedWarehouse, ['reference' => 'ERD-DEUX']);
    actingFieldOfficer();

    $response = $this->get('/admin/terrain/entrepot/export?statut=submitted')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    $lines = array_values(array_filter(explode("\n", $response->streamedContent())));

    expect($lines)->toHaveCount(2)
        ->and($lines[0])->toContain('Nature de la marchandise')
        ->and($lines[1])->toContain('ERD-UN')->toContain('Pièces détachées')->toContain('12,5')->toContain('3 mois');
});

test('la fiche de chaque type de demande s’affiche', function (FieldRequestType $type, string $text) {
    $field = adminField(type: $type);
    actingFieldOfficer();

    $this->get(route('admin.field.show', $field))->assertOk()->assertSee($field->reference)->assertSee($text)->assertSee('Prendre en charge');
})->with([
    'parc' => [FieldRequestType::Parking, 'Parc de Vridi'],
    'entrepôt' => [FieldRequestType::BondedWarehouse, 'Pièces détachées'],
    'transit' => [FieldRequestType::Transit, 'IM7-TEST-001'],
    'escorte' => [FieldRequestType::Escort, 'Bouaké'],
]);

test('prendre en charge, puis confier la demande à un autre agent', function () {
    $field = adminField();
    $officer = actingFieldOfficer();
    $colleague = confirmedAgent(StaffRole::FieldOfficer);

    $this->post(route('admin.field.take', $field))->assertRedirect(route('admin.field.show', $field))->assertSessionHas('success');
    expect($field->fresh())->status->toBe(FieldRequestStatus::InReview)->assigned_to->toBe($officer->id);

    $this->post(route('admin.field.assign', $field), ['agent' => $colleague->uuid])->assertSessionHas('success');
    expect($field->fresh()->assigned_to)->toBe($colleague->id);

    $this->post(route('admin.field.assign', $field), ['agent' => confirmedAgent(StaffRole::BscOfficer)->uuid])->assertSessionHasErrors('agent');
    expect($field->fresh()->assigned_to)->toBe($colleague->id);
});

test('confirmer avec un montant facultatif prévient le chargeur', function () {
    $field = adminField(FieldRequestStatus::InReview, FieldRequestType::Transit);
    $other = adminField(FieldRequestStatus::InReview, FieldRequestType::Transit);
    actingFieldOfficer();

    $this->post(route('admin.field.confirm', $field), ['_action' => 'confirm', 'amount_xof' => '25 000'])
        ->assertSessionHas('success', fn (string $message) => str_contains($message, "25\u{00A0}000\u{00A0}FCFA"));
    expect($field->fresh())->status->toBe(FieldRequestStatus::Confirmed)->amount_xof->toBe(25000);

    $this->post(route('admin.field.confirm', $other), ['_action' => 'confirm', 'amount_xof' => '12,5'])->assertSessionHasErrors('amount_xof');
    $this->post(route('admin.field.confirm', $other), ['_action' => 'confirm', 'amount_xof' => ''])->assertSessionHas('success');
    expect($other->fresh())->status->toBe(FieldRequestStatus::Confirmed)->amount_xof->toBeNull();
    Notification::assertSentTo($this->member, FieldRequestUpdated::class);
});

test('refuser exige un motif, transmis au chargeur', function () {
    $field = adminField(FieldRequestStatus::InReview);
    actingFieldOfficer();

    $this->post(route('admin.field.reject', $field), ['_action' => 'reject', 'reason' => ' '])->assertSessionHasErrors('reason');
    expect($field->fresh()->status)->toBe(FieldRequestStatus::InReview);

    $this->post(route('admin.field.reject', $field), ['_action' => 'reject', 'reason' => 'Parc fermé pour travaux'])->assertSessionHas('success');
    expect($field->fresh())->status->toBe(FieldRequestStatus::Rejected)->rejection_reason->toBe('Parc fermé pour travaux');
    Notification::assertSentTo($this->member, FieldRequestUpdated::class);
    $this->get(route('admin.field.show', $field))->assertSee('Motif : Parc fermé pour travaux');
});

test('une transition impossible ramène à la fiche avec un message clair', function () {
    $field = adminField();
    actingFieldOfficer();

    $this->post(route('admin.field.confirm', $field), ['_action' => 'confirm'])
        ->assertRedirect(route('admin.field.show', $field))
        ->assertSessionHas('error', 'Action impossible : le dossier est au statut « À confirmer » et ne peut pas passer à « Confirmée ».');
    $this->post(route('admin.field.complete', $field))->assertSessionHas('error');

    $cancelled = adminField(FieldRequestStatus::Cancelled);
    $this->post(route('admin.field.assign', $cancelled), ['agent' => auth()->user()->uuid])
        ->assertSessionHas('error', 'Cette demande est au statut « Annulée » : elle ne peut plus être confiée à un agent.');
    expect($field->fresh()->status)->toBe(FieldRequestStatus::Submitted);
});

test('parc : entrée et sortie d’un camion réservé, puis réalisation', function () {
    $officer = actingFieldOfficer();
    $field = confirmedField(FieldRequestType::Parking, $officer);

    $this->post(route('admin.parking.sites.check-in', $this->parking), ['plate' => '1234 ab 01', 'field_request' => $field->uuid, 'return' => 'demande'])
        ->assertRedirect(route('admin.field.show', $field).'#passages')->assertSessionHas('success');
    $stay = ParkingStay::query()->sole();
    expect($stay)->plate->toBe('1234 AB 01')->field_request_id->toBe($field->id)
        ->and($this->parking->fresh()->occupied)->toBe(1);

    $this->post(route('admin.field.complete', $field))->assertSessionHas('error', 'Un camion de cette réservation est encore dans le parc : enregistrez d’abord sa sortie.');
    $this->get(route('admin.field.show', $field))->assertSee('1234 AB 01')->assertDontSee('Déclarer réalisée');

    $this->post(route('admin.parking.stays.check-out', $stay))->assertRedirect(route('admin.parking.sites.show', $this->parking))->assertSessionHas('success');
    $this->post(route('admin.parking.stays.check-out', $stay))->assertSessionHas('error', 'La sortie de ce camion est déjà enregistrée.');
    expect($this->parking->fresh()->occupied)->toBe(0);

    $this->post(route('admin.field.complete', $field))->assertSessionHas('success');
    expect($field->fresh()->status)->toBe(FieldRequestStatus::Done);
});

test('parc : les entrées refusées par le domaine sont expliquées', function () {
    actingFieldOfficer();
    $url = route('admin.parking.sites.check-in', $this->parking);

    $this->post($url, ['plate' => 'AB-12@'])->assertSessionHasErrors('plate', errorBag: 'checkin');
    $this->post($url, ['plate' => '1111 AA 01'])->assertSessionHas('success');
    $this->post($url, ['plate' => '1111 AA 01'])->assertSessionHas('error', 'Ce camion est déjà entré dans un parc sans en être sorti.');
    $this->post($url, ['plate' => '2222 AA 01'])->assertSessionHas('success');
    $this->post($url, ['plate' => '3333 AA 01'])->assertSessionHas('error', 'Ce parc est complet.');

    $closed = Parking::factory()->create(['is_active' => false]);
    $this->post(route('admin.parking.sites.check-in', $closed), ['plate' => '4444 AA 01'])->assertSessionHas('error', 'Ce parc est fermé.');

    $elsewhere = adminField(FieldRequestStatus::Confirmed);
    $other = Parking::factory()->create(['is_active' => true]);
    $this->post(route('admin.parking.sites.check-in', $other), ['plate' => '5555 AA 01', 'field_request' => $elsewhere->uuid])->assertSessionHasErrors('field_request', errorBag: 'checkin');

    $pending = adminField(FieldRequestStatus::InReview);
    $this->post(route('admin.parking.sites.check-in', $other), ['plate' => '6666 AA 01', 'field_request' => $pending->uuid])
        ->assertSessionHas('error', 'Cette demande est au statut « En étude » : elle doit d’abord être confirmée.');

    expect($this->parking->fresh()->occupied)->toBe(2)->and(ParkingStay::query()->count())->toBe(2);
    $this->get(route('admin.parking.sites.show', $this->parking))->assertSee('1111 AA 01')->assertSee('Ce parc est complet');
});

test('parc : création et modification, capacité laissée [à fournir]', function () {
    actingFieldOfficer();

    $this->post(route('admin.parking.sites.store'), ['name' => 'Parc de San Pedro', 'site' => 'san_pedro_port', 'capacity' => '', 'is_active' => '1'])->assertRedirect();
    $parking = Parking::query()->where('name', 'Parc de San Pedro')->sole();
    expect($parking->capacity)->toBeNull()->and($parking->is_active)->toBeTrue();

    $this->get(route('admin.parking.sites.index'))->assertSee('Parc de San Pedro')->assertSee('[à fournir]');
    $this->put(route('admin.parking.sites.update', $parking), ['name' => 'Parc de San Pedro', 'site' => 'san_pedro_port', 'capacity' => '40', 'lat' => '4,75', 'is_active' => '0'])->assertRedirect();
    expect($parking->fresh())->capacity->toBe(40)->is_active->toBeFalse()->lat->toBe('4.7500000');
    $this->post(route('admin.parking.sites.store'), ['site' => 'lune'])->assertSessionHasErrors(['name', 'site']);
});

test('entrepôt : lots, sorties fractionnées, puis réalisation', function () {
    $officer = actingFieldOfficer();
    $field = confirmedField(FieldRequestType::BondedWarehouse, $officer);

    $this->post(route('admin.field.lots.store', $field), ['description' => ''])->assertSessionHasErrors('description', errorBag: 'lot');
    $this->post(route('admin.field.lots.store', $field), ['description' => 'Palettes de pièces', 'weight_t' => '10,5'])->assertSessionHas('success');
    $lot = WarehouseLot::query()->sole();

    $release = route('admin.field.lots.release', [$field, $lot->uuid]);
    $this->post($release, ['_action' => "release-{$lot->uuid}", 'weight_t' => '20'])->assertSessionHasErrors('weight_t');
    $this->post($release, ['_action' => "release-{$lot->uuid}", 'weight_t' => '4', 'reference' => 'DS-001'])->assertSessionHas('success');
    expect($lot->fresh()->released_at)->toBeNull();

    $this->post(route('admin.field.complete', $field))->assertSessionHas('error', 'Un lot de cette demande est encore en entrepôt : enregistrez d’abord sa sortie.');
    $this->get(route('admin.warehouse.lots'))->assertSee('Palettes de pièces');
    $this->get(route('admin.field.show', $field))->assertSee('Enregistrer une sortie')->assertSee('Enregistrer le lot')->assertSee('Reste en entrepôt');

    $this->post($release, ['_action' => "release-{$lot->uuid}", 'weight_t' => '6,5'])->assertSessionHas('success', fn (string $message) => str_contains($message, 'entièrement sorti'));
    $this->post($release, ['_action' => "release-{$lot->uuid}", 'final' => '1'])->assertSessionHas('error', 'Ce lot est déjà entièrement sorti.');
    expect($lot->fresh()->release_batches)->toHaveCount(2);

    $this->get(route('admin.field.show', $field))->assertSee('Sortie de lot enregistrée')->assertSee('DS-001');
    $this->post(route('admin.field.complete', $field))->assertSessionHas('success');
    expect($field->fresh()->status)->toBe(FieldRequestStatus::Done);
});

test('entrepôt : un lot n’entre que sur une demande d’entrepôt confirmée', function () {
    actingFieldOfficer();
    $transit = adminField(FieldRequestStatus::Confirmed, FieldRequestType::Transit);
    $pending = adminField(FieldRequestStatus::InReview, FieldRequestType::BondedWarehouse);

    $this->post(route('admin.field.lots.store', $transit), ['description' => 'Lot'])->assertSessionHas('error', 'Cette opération ne concerne pas une demande de type « Transit ».');
    $this->post(route('admin.field.lots.store', $pending), ['description' => 'Lot'])->assertSessionHas('error', 'Cette demande est au statut « En étude » : elle doit d’abord être confirmée.');
    expect(WarehouseLot::query()->count())->toBe(0);
});

test('escorte : la confirmation planifie la mission, sa fin réalise la demande', function () {
    $officer = actingFieldOfficer();
    $convoy = Convoy::factory()->for($this->organization)->create();
    $field = adminField(FieldRequestStatus::InReview, FieldRequestType::Escort, ['assigned_to' => $officer->id, 'convoy_id' => $convoy->id]);

    $this->post(route('admin.field.confirm', $field), ['_action' => 'confirm', 'team_label' => 'Brigade Nord'])->assertSessionHas('success');
    $mission = EscortMission::query()->sole();
    expect($mission)->team_label->toBe('Brigade Nord')->status->toBe(EscortMissionStatus::Planned)
        ->and($convoy->fresh()->escorted)->toBeTrue();

    $this->get(route('admin.field.show', $field))->assertSee('Enregistrer le départ')->assertSee('Enregistrer la mission')->assertSee($convoy->reference)->assertDontSee('Déclarer réalisée');
    $this->post(route('admin.field.complete', $field))->assertSessionHas('error', 'Une demande d’escorte est réalisée par la fin de sa mission.');
    $this->get(route('admin.escort.planning', ['semaine' => $mission->departure_at->format('Y-m-d')]))->assertSee($field->reference)->assertSee('Brigade Nord');

    $this->put(route('admin.field.mission.update', $field), ['team_label' => 'Brigade Sud', 'route' => "Abidjan\nYamoussoukro\nBouaké", 'departure_at' => 'demain'])
        ->assertSessionHasErrors('departure_at', errorBag: 'mission');
    $this->put(route('admin.field.mission.update', $field), ['team_label' => 'Brigade Sud', 'route' => "Abidjan\n\nYamoussoukro\nBouaké", 'departure_at' => now()->addDays(4)->format('Y-m-d\TH:i')])
        ->assertSessionHas('success');
    expect($mission->fresh())->team_label->toBe('Brigade Sud')->route->toBe(['Abidjan', 'Yamoussoukro', 'Bouaké']);

    $this->post(route('admin.field.mission.finish', $field), ['_action' => 'mission-finish'])->assertSessionHas('error');
    $this->post(route('admin.field.mission.start', $field))->assertSessionHas('success');
    $this->post(route('admin.field.mission.finish', $field), ['_action' => 'mission-finish', 'report' => 'RAS sur le trajet'])->assertSessionHas('success');

    expect($mission->fresh())->status->toBe(EscortMissionStatus::Done)->report->toBe('RAS sur le trajet')
        ->and($field->fresh()->status)->toBe(FieldRequestStatus::Done);
    $this->put(route('admin.field.mission.update', $field), ['team_label' => 'Autre'])->assertSessionHas('error', 'Cette demande est au statut « Réalisée » : elle doit d’abord être confirmée.');
    $this->get(route('admin.field.show', $field))->assertSee('RAS sur le trajet')->assertSee('Fin de la mission d’escorte');
});

test('l’e-mail aux agents mène à la fiche de la demande', function () {
    $field = adminField();
    $officer = confirmedAgent(StaffRole::FieldOfficer);

    $mail = (new FieldRequestToReview($field))->toMail($officer);

    expect($mail->actionUrl)->toEndWith('/admin/terrain/demandes/'.$field->uuid);
    $this->actingAs($officer)->get(parse_url($mail->actionUrl, PHP_URL_PATH))->assertOk()->assertSee($field->reference);
});

<?php

use App\Actions\Field\CheckInTruck;
use App\Actions\Field\ConfirmFieldRequest;
use App\Actions\Field\RejectFieldRequest;
use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Models\ActivityLog;
use App\Models\FieldRequest;
use App\Models\Organization;
use App\Models\Parking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->officer = User::factory()->staff(StaffRole::FieldOfficer)->create(['name' => 'Agent Secret']);
    $this->parking = Parking::factory()->create(['capacity' => 10]);
    asShipper($this->owner);
    $this->key = fn () => ['Idempotency-Key' => (string) Str::uuid()];
});

test('tous les points d’accès refusent un invité, sauf la liste des parcs', function (string $method, string $path) {
    $this->flushHeaders();
    app('auth')->forgetGuards();
    $path = str_replace('{uuid}', fieldRequestAt(FieldRequestStatus::Draft, $this->organization)->uuid, $path);

    $this->json($method, '/api/v1'.$path)->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
})->with([
    ['GET', '/field-requests'], ['POST', '/field-requests'], ['GET', '/field-requests/{uuid}'], ['PATCH', '/field-requests/{uuid}'],
    ['POST', '/field-requests/{uuid}/submit'], ['POST', '/field-requests/{uuid}/cancel'], ['GET', '/field-requests/{uuid}/history'],
]);

test('une demande d’une autre structure n’existe pas, quel que soit le point d’accès', function () {
    $request = fieldRequestAt(FieldRequestStatus::Draft, $this->organization);
    asShipper(User::factory()->inOrganization()->create());
    $base = "/api/v1/field-requests/{$request->uuid}";

    foreach ([
        fn () => $this->getJson($base), fn () => $this->patchJson($base, ['details' => ['trucks_count' => 'faux']]), fn () => $this->postJson("{$base}/submit", headers: ($this->key)()),
        fn () => $this->postJson("{$base}/cancel"), fn () => $this->getJson("{$base}/history"),
        fn () => $this->postJson('/api/v1/payments', ['payable_type' => 'field_request', 'payable_uuid' => $request->uuid], ($this->key)()),
    ] as $call) {
        $call()->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    $this->getJson('/api/v1/field-requests')->assertOk()->assertJsonCount(0, 'data');
    expect($request->fresh()->status)->toBe(FieldRequestStatus::Draft);
});

test('créer, compléter, puis envoyer ; les champs réservés sont ignorés ; envoi idempotent', function () {
    $url = '/api/v1/field-requests/'.$this->postJson('/api/v1/field-requests', [
        'type' => 'parking', 'status' => 'confirmed', 'amount_xof' => 1, 'details' => ['trucks_count' => 2, 'goods' => 'ignoré', 'parking_id' => 99],
    ])->assertCreated()
        ->assertJsonPath('data.type', 'parking')->assertJsonPath('data.type_label', 'Parc de stationnement')->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.amount_xof', null)->assertJsonPath('data.details', ['trucks_count' => 2])->assertJsonPath('data.parking', null)
        ->assertJsonPath('data.missing_fields', ['requested_for', 'details.parking_uuid'])
        ->assertJsonPath('data.actions', ['can_edit' => true, 'can_submit' => true, 'can_cancel' => true, 'can_pay' => false])
        ->assertJsonMissingPath('data.id')->json('data.uuid');
    expect(ActivityLog::query()->where('action', 'field_request.created')->sole())->channel->value->toBe('api')->changes->toBe(['type' => 'parking']);

    $this->postJson("{$url}/submit")->assertStatus(400)->assertJsonPath('code', 'idempotency.key_required');
    $this->postJson("{$url}/submit", headers: ($this->key)())->assertUnprocessable()->assertJsonPath('code', 'validation.failed')
        ->assertJsonValidationErrors(['requested_for', 'details.parking_uuid']);
    $this->patchJson($url, ['requested_for' => 'demain', 'details' => ['trucks_count' => 0]])->assertUnprocessable()->assertJsonValidationErrors(['requested_for', 'details.trucks_count']);
    $this->patchJson($url, ['type' => 'escort', ...fieldInput(FieldRequestType::Parking, ['parking_uuid' => $this->parking->uuid])])->assertOk()
        ->assertJsonPath('data.type', 'parking')->assertJsonPath('data.parking.uuid', $this->parking->uuid)->assertJsonPath('data.parking.site_label', 'Zone portuaire d’Abidjan')
        ->assertJsonPath('data.details.plates', ['1234 AB 01'])->assertJsonMissingPath('data.details.parking_id')->assertJsonPath('data.missing_fields', []);

    $key = ($this->key)();
    $first = $this->postJson("{$url}/submit", headers: $key)->assertOk()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.status_label', 'À confirmer')->json();
    expect($first['data']['submitted_at'])->not->toBeNull()
        ->and($this->postJson("{$url}/submit", headers: $key)->assertOk()->assertHeader('Idempotency-Replayed', 'true')->json())->toBe($first);
    $this->postJson("{$url}/submit", headers: ($this->key)())->assertConflict()->assertJsonPath('code', 'field_request.invalid_transition');
    $this->patchJson($url, ['details' => ['trucks_count' => 3]])->assertConflict()->assertJsonPath('code', 'field_request.not_editable');
});

test('chaque type a ses champs : ceux d’un autre type sont ignorés', function (FieldRequestType $type, array $expected) {
    $data = $this->postJson('/api/v1/field-requests', ['type' => $type->value, ...fieldInput($type), 'details' => [...fieldInput($type)['details'], 'declaration_number' => 'X', 'from' => 'Y']])
        ->assertCreated()->json('data');

    expect(array_keys($data['details']))->toEqualCanonicalizing($expected)->and($data['reference'])->toStartWith($type->referencePrefix().'-');
})->with([
    'entrepôt' => [FieldRequestType::BondedWarehouse, ['goods', 'weight_t', 'volume_m3', 'duration', 'duration_label']],
    'transit' => [FieldRequestType::Transit, ['declaration_number', 'from_location', 'to_warehouse', 'containers_count']],
    'escorte' => [FieldRequestType::Escort, ['from', 'to', 'vehicles_count', 'goods']],
]);

test('type absent ou inconnu : 422', function () {
    $this->postJson('/api/v1/field-requests', ['details' => []])->assertUnprocessable()->assertJsonValidationErrors('type');
    $this->postJson('/api/v1/field-requests', ['type' => 'sysanev'])->assertUnprocessable()->assertJsonValidationErrors('type');
    expect(FieldRequest::query()->count())->toBe(0);
});

test('un simple agent prépare et annule un brouillon, sans envoyer ni annuler une demande envoyée', function () {
    asShipper(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());
    $url = '/api/v1/field-requests/'.$this->postJson('/api/v1/field-requests', ['type' => 'transit', ...fieldInput(FieldRequestType::Transit)])
        ->assertCreated()->assertJsonPath('data.actions.can_submit', false)->json('data.uuid');
    $this->postJson("{$url}/submit", headers: ($this->key)())->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    $this->postJson("{$url}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');

    $this->postJson('/api/v1/field-requests/'.fieldRequestAt(FieldRequestStatus::Submitted, $this->organization)->uuid.'/cancel')->assertForbidden();
});

test('annulation : 409 le jour souhaité ou une fois la prestation commencée', function () {
    $late = fieldRequestAt(FieldRequestStatus::Confirmed, $this->organization, data: ['requested_for' => now()->startOfDay()->addHour()]);
    $this->getJson("/api/v1/field-requests/{$late->uuid}")->assertJsonPath('data.actions.can_cancel', false);
    $this->postJson("/api/v1/field-requests/{$late->uuid}/cancel")->assertConflict()->assertJsonPath('code', 'field_request.past_due');

    $started = fieldRequestAt(FieldRequestStatus::Confirmed, $this->organization);
    app(CheckInTruck::class)->handle($this->parking, $this->officer, 'AA 11', $started);
    $this->getJson("/api/v1/field-requests/{$started->uuid}")->assertOk()->assertJsonPath('data.parking_stays.0.plate', 'AA 11')
        ->assertJsonPath('data.parking_stays.0.checked_out_at', null);
    $this->postJson("/api/v1/field-requests/{$started->uuid}/cancel")->assertConflict()->assertJsonPath('code', 'field_request.started');

    $this->postJson('/api/v1/field-requests/'.fieldRequestAt(FieldRequestStatus::Done, $this->organization)->uuid.'/cancel')
        ->assertConflict()->assertJsonPath('code', 'field_request.invalid_transition');
});

test('confirmée avec un montant : paiement par le module Paiements, statut inchangé', function () {
    $request = fieldRequestAt(FieldRequestStatus::InReview, $this->organization);
    $this->postJson('/api/v1/payments', ['payable_type' => 'field_request', 'payable_uuid' => $request->uuid], ($this->key)())->assertConflict()->assertJsonPath('code', 'payment.not_due');

    app(ConfirmFieldRequest::class)->handle($request, $this->officer, 20000);
    $this->getJson("/api/v1/field-requests/{$request->uuid}")->assertJsonPath('data.amount_xof', 20000)->assertJsonPath('data.actions.can_pay', true)->assertJsonPath('data.payment', null);

    $payment = $this->postJson('/api/v1/payments', ['payable_type' => 'field_request', 'payable_uuid' => $request->uuid, 'amount_xof' => 1], ($this->key)())
        ->assertCreated()->assertJsonPath('payment.amount_xof', 20000)->assertJsonPath('payment.payable_type', 'field_request')->json('payment');
    paymentWebhook(['reference' => Payment::query()->where('uuid', $payment['uuid'])->value('provider_reference'), 'status' => 'paid', 'amount_xof' => 20000])->assertOk();

    asShipper($this->owner);
    $this->getJson("/api/v1/field-requests/{$request->uuid}")->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.payment.status', 'paid')
        ->assertJsonPath('data.actions.can_pay', false)->assertJsonPath('data.actions.can_cancel', false);
    $this->postJson("/api/v1/field-requests/{$request->uuid}/cancel")->assertConflict()->assertJsonPath('code', 'payment.already_paid');
});

test('historique et refus : motif lu, jamais le nom de l’agent', function () {
    $request = fieldRequestAt(FieldRequestStatus::InReview, $this->organization, FieldRequestType::Escort);
    app(RejectFieldRequest::class)->handle($request, $this->officer, 'Trajet non couvert');

    $this->getJson("/api/v1/field-requests/{$request->uuid}/history")->assertOk()->assertDontSee('Agent Secret')
        ->assertJsonPath('data.0.by', 'oic')->assertJsonPath('data.0.to_label', 'Refusée')->assertJsonPath('data.0.comment', 'Trajet non couvert');
    $this->getJson("/api/v1/field-requests/{$request->uuid}")->assertJsonPath('data.rejection_reason', 'Trajet non couvert')->assertJsonPath('data.escort_mission', null);
});

test('escorte confirmée : mission visible sans son rapport', function () {
    $request = fieldRequestAt(FieldRequestStatus::InReview, $this->organization, FieldRequestType::Escort);
    app(ConfirmFieldRequest::class)->handle($request, $this->officer, teamLabel: 'Équipe A');
    $request->escortMission()->update(['report' => 'Confidentiel']);

    $this->getJson("/api/v1/field-requests/{$request->uuid}")->assertOk()->assertDontSee('Confidentiel')
        ->assertJsonPath('data.escort_mission.status', 'planned')->assertJsonPath('data.escort_mission.team_label', 'Équipe A')
        ->assertJsonPath('data.escort_mission.route', ['Abidjan', 'Bouaké']);
});

test('client_uuid et X-Organization protègent une reprise hors connexion', function () {
    $uuid = (string) Str::uuid();
    $first = $this->postJson('/api/v1/field-requests', ['type' => 'escort', 'client_uuid' => $uuid, 'details' => ['from' => 'Man']])->assertCreated()->json('data.uuid');
    $this->postJson('/api/v1/field-requests', ['type' => 'escort', 'client_uuid' => strtoupper($uuid), 'details' => ['from' => 'Daloa']])->assertOk()
        ->assertJsonPath('data.uuid', $first)->assertJsonPath('data.details.from', 'Man');

    foreach (['getJson' => [], 'postJson' => [['type' => 'escort']]] as $method => $body) {
        $this->{$method}('/api/v1/field-requests', ...[...$body, ['X-Organization' => (string) Str::uuid()]])->assertConflict()->assertJsonPath('code', 'organization.not_active');
    }
    expect(FieldRequest::query()->count())->toBe(1);
});

test('liste : filtres, recherche, tri et nombre de requêtes', function () {
    foreach ([[FieldRequestType::Parking, FieldRequestStatus::Draft], [FieldRequestType::Escort, FieldRequestStatus::Submitted], [FieldRequestType::BondedWarehouse, FieldRequestStatus::Confirmed]] as $i => [$type, $status]) {
        fieldRequestAt($status, $this->organization, $type, ['created_at' => now()->addMinutes($i), 'reference' => "{$type->referencePrefix()}-2030-0000{$i}"]);
    }
    fieldRequestAt(FieldRequestStatus::Submitted, Organization::factory()->create(), FieldRequestType::Escort);
    $references = fn (string $query) => collect($this->getJson('/api/v1/field-requests?'.$query)->assertOk()->json('data'))->pluck('reference')->map(fn ($r) => substr($r, -1))->implode('');

    expect($references(''))->toBe('210')->and($references('sort=created_at'))->toBe('012')->and($references('filter[type]=escort'))->toBe('1')
        ->and($references('filter[status]=draft,confirmed'))->toBe('20')->and($references('filter[q]=bouak'))->toBe('1')->and($references('filter[q]=pièces'))->toBe('2');

    foreach (['filter[type]=sysanev', 'filter[status]=awarded', 'sort=details', 'page[size]=101'] as $bad) {
        $this->getJson('/api/v1/field-requests?'.$bad)->assertUnprocessable();
    }

    $count = function () {
        asShipper($this->owner->fresh());
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/v1/field-requests')->assertOk();

        return count(DB::getQueryLog());
    };
    $few = $count();
    foreach (range(1, 5) as $i) {
        fieldRequestAt(FieldRequestStatus::Submitted, $this->organization, $i % 2 ? FieldRequestType::Parking : FieldRequestType::Escort);
    }
    expect($count())->toBe($few);
});

test('parcs : liste publique des parcs ouverts, places inconnues sans capacité', function () {
    Parking::factory()->create(['name' => 'Parc sans capacité', 'site' => 'san_pedro_port']);
    Parking::factory()->create(['name' => 'Parc fermé', 'is_active' => false]);
    $this->parking->forceFill(['occupied' => 4])->save();
    $this->flushHeaders();
    app('auth')->forgetGuards();

    $data = $this->getJson('/api/v1/parkings', ['Accept-Language' => 'fr'])->assertOk()->assertJsonCount(2, 'data')->assertDontSee('Parc fermé')->json('data');
    expect(collect($data)->firstWhere('uuid', $this->parking->uuid))->toMatchArray(['capacity' => 10, 'occupied' => 4, 'available' => 6])
        ->and(collect($data)->firstWhere('name', 'Parc sans capacité'))->toMatchArray(['capacity' => null, 'available' => null, 'site_label' => 'Zone portuaire de San Pedro']);
});

test('le tableau de bord et la recherche comptent les demandes envoyées par l’API', function () {
    $request = fieldRequestAt(FieldRequestStatus::Draft, $this->organization, FieldRequestType::Transit);
    $this->postJson("/api/v1/field-requests/{$request->uuid}/submit", headers: ($this->key)())->assertOk();
    $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.counters.field_requests_pending', 1);
    $this->getJson('/api/v1/search?q='.$request->reference)->assertOk()->assertJsonPath('data.0.type', 'field_request');
});

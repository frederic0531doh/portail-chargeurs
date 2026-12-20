<?php

use App\Actions\Dut\CancelDutOnRequest;
use App\Actions\Dut\GenerateDutPdf;
use App\Enums\BscStatus;
use App\Enums\DutStatus;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Models\ActivityLog;
use App\Models\DutDocument;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    asShipper($this->owner);
    $this->key = fn () => ['Idempotency-Key' => (string) Str::uuid()];
});

test('tous les points d’accès refusent un invité', function (string $method, string $path) {
    $this->flushHeaders();
    app('auth')->forgetGuards();
    $path = str_replace('{dut}', dutAt(DutStatus::Draft, $this->organization)->uuid, $path);

    $this->json($method, '/api/v1'.$path)->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
})->with([
    ['GET', '/dut'], ['POST', '/dut'], ['GET', '/dut/{dut}'], ['PATCH', '/dut/{dut}'], ['POST', '/dut/{dut}/issue'], ['POST', '/dut/{dut}/depart'],
    ['POST', '/dut/{dut}/deliver'], ['POST', '/dut/{dut}/cancel'], ['GET', '/dut/{dut}/history'], ['GET', '/dut/{dut}/pdf'], ['GET', '/dut/{dut}/pdf/download'],
]);

test('un DUT d’une autre structure n’existe pas, quel que soit le point d’accès', function () {
    $dut = dutAt(DutStatus::Issued, $this->organization);
    $link = url()->temporarySignedRoute('api.v1.dut.pdf.download', now()->addMinute(), ['dut' => $dut->uuid]);
    asShipper(User::factory()->inOrganization()->create());
    $base = "/api/v1/dut/{$dut->uuid}";

    foreach ([
        fn () => $this->getJson($base), fn () => $this->patchJson($base, ['weight_kg' => 'faux']), fn () => $this->postJson("{$base}/issue"), fn () => $this->postJson("{$base}/depart"),
        fn () => $this->postJson("{$base}/deliver"), fn () => $this->postJson("{$base}/cancel"), fn () => $this->getJson("{$base}/history"), fn () => $this->getJson("{$base}/pdf"), fn () => $this->getJson($link),
    ] as $call) {
        $call()->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    $this->getJson('/api/v1/dut')->assertOk()->assertJsonCount(0, 'data');
    expect($dut->fresh()->status)->toBe(DutStatus::Issued);
});

test('créer, compléter, puis émettre ; les champs réservés sont ignorés', function () {
    $bsc = bscAt(BscStatus::Validated, $this->organization);
    $url = '/api/v1/dut/'.$this->postJson('/api/v1/dut', ['origin' => 'Abidjan', 'tractor_plate' => '1234 ab 01', 'status' => 'issued', 'qr_token' => 'x', 'convoy_id' => 1])->assertCreated()
        ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.vehicle.tractor_plate', '1234 AB 01')->assertJsonPath('data.verification_url', null)
        ->assertJsonPath('data.missing_fields', ['carrier_name', 'driver_name', 'destination', 'goods_description', 'departure_at'])
        ->assertJsonPath('data.actions', ['can_edit' => true, 'can_issue' => true, 'can_cancel' => true, 'can_depart' => false, 'can_deliver' => false, 'can_download_pdf' => false])
        ->assertJsonMissingPath('data.id')->assertJsonMissingPath('data.qr_token')->json('data.uuid');
    expect(ActivityLog::query()->where('action', 'dut_document.created')->sole()->channel->value)->toBe('api');

    $this->postJson("{$url}/issue")->assertStatus(400)->assertJsonPath('code', 'idempotency.key_required');
    $this->postJson("{$url}/issue", headers: ($this->key)())->assertUnprocessable()->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors(['driver_name', 'departure_at']);
    $this->patchJson($url, ['departure_at' => 'demain'])->assertUnprocessable()->assertJsonValidationErrors('departure_at');
    $this->patchJson($url, ['bsc_uuid' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors('bsc_uuid');
    $this->patchJson($url, dutInput(['bsc_uuid' => $bsc->uuid]))->assertOk()->assertJsonPath('data.bsc', ['uuid' => $bsc->uuid, 'reference' => $bsc->reference])
        ->assertJsonPath('data.departure_at', '2026-12-22T00:00:00+00:00')->assertJsonPath('data.missing_fields', []);

    $key = ($this->key)();
    $first = $this->postJson("{$url}/issue", headers: $key)->assertOk()->assertJsonPath('data.status', 'issued')->json();
    expect($first['data']['verification_url'])->toContain('/verifier/dut/')->and($first['data']['issued_at'])->not->toBeNull();
    expect($this->postJson("{$url}/issue", headers: $key)->assertOk()->assertHeader('Idempotency-Replayed', 'true')->json())->toBe($first);
    $this->postJson("{$url}/issue", headers: ($this->key)())->assertConflict()->assertJsonPath('code', 'dut.invalid_transition');
    $this->patchJson($url, ['origin' => 'Man'])->assertConflict()->assertJsonPath('code', 'dut.not_editable');
});

test('départ, arrivée et annulation : un second envoi est refusé', function () {
    $url = '/api/v1/dut/'.dutAt(DutStatus::Issued, $this->organization)->uuid;
    $this->postJson("{$url}/deliver")->assertConflict()->assertJsonPath('code', 'dut.invalid_transition');
    $this->postJson("{$url}/depart")->assertOk()->assertJsonPath('data.status', 'in_transit')->assertJsonPath('data.actions.can_deliver', true);
    $this->postJson("{$url}/depart")->assertConflict();
    $this->postJson("{$url}/cancel")->assertConflict();
    expect($this->postJson("{$url}/deliver")->assertOk()->assertJsonPath('data.status', 'delivered')->json('data.arrived_at'))->not->toBeNull();

    $this->postJson('/api/v1/dut/'.dutAt(DutStatus::Issued, $this->organization)->uuid.'/cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
});

test('un simple agent prépare et annule un brouillon, sans émettre ni suivre', function () {
    asShipper(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());
    $url = '/api/v1/dut/'.$this->postJson('/api/v1/dut', dutInput())->assertCreated()->assertJsonPath('data.actions.can_issue', false)->json('data.uuid');
    $this->postJson("{$url}/issue", headers: ($this->key)())->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    $this->postJson("{$url}/cancel")->assertOk();

    $issued = '/api/v1/dut/'.dutAt(DutStatus::Issued, $this->organization)->uuid;
    $this->postJson("{$issued}/depart")->assertForbidden();
    $this->postJson("{$issued}/cancel")->assertForbidden();
});

test('une structure non vérifiée n’émet pas ; suspendue, elle ne crée rien', function () {
    $dut = dutAt(DutStatus::Draft, $this->organization);
    $this->organization->forceFill(['verification_status' => 'pending'])->save();
    $this->postJson("/api/v1/dut/{$dut->uuid}/issue", headers: ($this->key)())->assertForbidden();
    $this->postJson('/api/v1/dut')->assertCreated();

    $this->organization->forceFill(['verification_status' => 'suspended'])->save();
    asShipper($this->owner->fresh());
    $this->postJson('/api/v1/dut')->assertForbidden();
    $this->getJson("/api/v1/dut/{$dut->uuid}")->assertOk()->assertJsonPath('data.actions.can_edit', false);
});

test('client_uuid et X-Organization protègent une reprise hors connexion', function () {
    $uuid = (string) Str::uuid();
    $first = $this->postJson('/api/v1/dut', ['client_uuid' => $uuid, 'origin' => 'Man'])->assertCreated()->json('data.uuid');
    $this->postJson('/api/v1/dut', ['client_uuid' => strtoupper($uuid), 'origin' => 'Daloa'])->assertOk()->assertJsonPath('data.uuid', $first)->assertJsonPath('data.route.origin', 'Man');

    foreach (['getJson' => [], 'postJson' => [[]]] as $method => $body) {
        $this->{$method}('/api/v1/dut', ...[...$body, ['X-Organization' => (string) Str::uuid()]])->assertConflict()->assertJsonPath('code', 'organization.not_active');
    }
    expect(DutDocument::query()->count())->toBe(1);
});

test('liste : filtres, recherche, tri et nombre de requêtes', function () {
    foreach ([[DutStatus::Draft, 'Riz', 'AA 11'], [DutStatus::Issued, 'Ciment', 'BB 22'], [DutStatus::Delivered, 'Riz brisé', 'CC 33']] as $i => [$status, $goods, $plate]) {
        dutAt($status, $this->organization, ['goods_description' => $goods, 'tractor_plate' => $plate, 'created_at' => now()->addMinutes($i), 'reference' => "DUT-2030-0000{$i}"]);
    }
    dutAt(DutStatus::Issued, Organization::factory()->create(), ['tractor_plate' => 'BB 22']);
    $references = fn (string $query) => collect($this->getJson('/api/v1/dut?'.$query)->assertOk()->json('data'))->pluck('reference')->map(fn ($r) => substr($r, -1))->implode('');

    expect($references(''))->toBe('210')->and($references('sort=created_at'))->toBe('012')->and($references('filter[status]=draft,issued'))->toBe('10')
        ->and($references('filter[q]=riz'))->toBe('20')->and($references('filter[q]=bb22'))->toBe('1');

    foreach (['filter[status]=submitted', 'sort=driver_name', 'page[size]=101'] as $bad) {
        $this->getJson('/api/v1/dut?'.$bad)->assertUnprocessable();
    }

    $count = function () {
        asShipper($this->owner->fresh());
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/v1/dut')->assertOk();

        return count(DB::getQueryLog());
    };
    $few = $count();
    foreach (range(1, 5) as $i) {
        dutAt(DutStatus::Issued, $this->organization);
    }
    expect($count())->toBe($few);
});

test('historique : annulation par l’OIC avec son motif, jamais le nom de l’agent', function () {
    $dut = dutAt(DutStatus::Issued, $this->organization);
    app(CancelDutOnRequest::class)->handle($dut, User::factory()->staff(StaffRole::DutOfficer)->create(['name' => 'Agent Secret']), 'Camion en panne');

    $this->getJson("/api/v1/dut/{$dut->uuid}/history")->assertOk()->assertDontSee('Agent Secret')->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.by', 'oic')->assertJsonPath('data.0.to_label', 'Annulé')->assertJsonPath('data.0.comment', 'Camion en panne');
    $this->getJson("/api/v1/dut/{$dut->uuid}")->assertJsonPath('data.cancellation_reason', 'Camion en panne');
});

test('PDF : refusé avant l’émission et après une annulation, en préparation, puis téléchargeable', function () {
    foreach ([DutStatus::Draft, DutStatus::Cancelled] as $status) {
        $dut = dutAt($status, $this->organization, ['pdf_path' => 'dut/fuite.pdf']);
        $this->getJson("/api/v1/dut/{$dut->uuid}/pdf")->assertConflict()->assertJsonPath('code', 'dut.not_issued');
        $this->getJson(url()->temporarySignedRoute('api.v1.dut.pdf.download', now()->addMinute(), ['dut' => $dut->uuid]))->assertConflict();
    }

    $dut = dutAt(DutStatus::Issued, $this->organization);
    $this->getJson("/api/v1/dut/{$dut->uuid}/pdf")->assertConflict()->assertJsonPath('code', 'dut.pdf_pending')->assertJsonPath('retry_after', 30);

    app(GenerateDutPdf::class)->handle($dut);
    $link = $this->getJson("/api/v1/dut/{$dut->uuid}/pdf")->assertOk()->json('data.download_url');
    $this->get($link)->assertOk()->assertDownload($dut->reference.'.pdf');
    $this->getJson(Str::before($link, '?'))->assertForbidden();
    $this->travel(16)->minutes();
    $this->getJson($link)->assertForbidden();
});

test('vérification publique par le jeton du QR code, sans compte', function () {
    $dut = dutAt(DutStatus::InTransit, $this->organization);
    $this->flushHeaders();
    app('auth')->forgetGuards();

    $data = $this->getJson('/api/v1/verify/dut/'.Str::afterLast($dut->verificationUrl(), '/'), ['Accept-Language' => 'fr'])->assertOk()
        ->assertJsonPath('data.is_valid', true)->assertJsonPath('data.status_label', 'En transit')->json('data');
    expect(array_keys($data))->toEqualCanonicalizing(['reference', 'status', 'status_label', 'status_color', 'is_valid', 'issued_at', 'departure_at', 'carrier_name', 'tractor_plate', 'trailer_plate', 'origin', 'destination']);
    $this->getJson('/api/v1/verify/dut/inconnu')->assertNotFound()->assertJsonPath('code', 'not_found');
});

test('le tableau de bord et la recherche comptent les DUT émis par l’API', function () {
    $dut = dutAt(DutStatus::Draft, $this->organization);
    $this->postJson("/api/v1/dut/{$dut->uuid}/issue", headers: ($this->key)())->assertOk();
    $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.counters.dut_issued_this_month', 1)->assertJsonPath('data.counters.dut_in_transit', 0);
    $this->postJson("/api/v1/dut/{$dut->uuid}/depart")->assertOk();
    $this->getJson('/api/v1/dashboard')->assertJsonPath('data.counters.dut_in_transit', 1);
    $this->getJson('/api/v1/search?q='.$dut->reference)->assertOk()->assertJsonPath('data.0.type', 'dut')->assertJsonPath('data.0.status', 'in_transit');
});

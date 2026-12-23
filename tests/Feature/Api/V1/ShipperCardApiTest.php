<?php

use App\Actions\ShipperCard\CloseShipperCardRenewal;
use App\Actions\ShipperCard\GenerateShipperCardPdf;
use App\Actions\ShipperCard\RefuseShipperCardRequest;
use App\Enums\OrganizationRole;
use App\Enums\ShipperCardStatus;
use App\Enums\StaffRole;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\ShipperCard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    asShipper($this->owner);
    $this->key = fn () => ['Idempotency-Key' => (string) Str::uuid()];
});

test('tous les points d’accès de la carte refusent un invité', function (string $method, string $path) {
    $this->flushHeaders();
    app('auth')->forgetGuards();

    $this->json($method, '/api/v1'.$path)->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
})->with([['GET', '/shipper-card'], ['POST', '/shipper-card'], ['POST', '/shipper-card/renew'], ['GET', '/shipper-card/pdf']]);

test('sans carte : data nul, demande possible pour le titulaire seulement', function () {
    $this->getJson('/api/v1/shipper-card')->assertOk()
        ->assertExactJson(['data' => null, 'meta' => ['can_request' => true, 'fee_xof' => null, 'validity_months' => null]]);

    asShipper(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());
    $this->getJson('/api/v1/shipper-card')->assertOk()->assertJsonPath('meta.can_request', false);
    $this->postJson('/api/v1/shipper-card', headers: ($this->key)())->assertForbidden();
    $this->postJson('/api/v1/shipper-card/renew', headers: ($this->key)())->assertNotFound()->assertJsonPath('code', 'not_found');
    $this->getJson('/api/v1/shipper-card/pdf')->assertNotFound();
});

test('demande de carte : clé obligatoire, rejouée à l’identique, une seule carte', function () {
    $this->postJson('/api/v1/shipper-card')->assertStatus(400)->assertJsonPath('code', 'idempotency.key_required');

    $key = ($this->key)();
    $body = ['status' => 'active', 'number' => 'X', 'amount_xof' => 1];
    $first = $this->postJson('/api/v1/shipper-card', $body, $key)->assertCreated()
        ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.number', null)->assertJsonPath('data.verification_url', null)
        ->assertJsonPath('data.request', ['kind' => 'first', 'requested_at' => '2027-01-10T09:00:00+00:00', 'amount_xof' => null, 'is_paid' => false])
        ->assertJsonPath('data.actions', ['can_request_renewal' => false, 'can_pay' => false, 'can_download_pdf' => false])
        ->assertJsonPath('data.organization.uuid', $this->organization->uuid)
        ->assertJsonMissingPath('data.id')->assertJsonMissingPath('data.qr_token')->json();

    expect($this->postJson('/api/v1/shipper-card', $body, $key)->assertCreated()->assertHeader('Idempotency-Replayed', 'true')->json())->toBe($first);
    $this->postJson('/api/v1/shipper-card', headers: ($this->key)())->assertConflict()->assertJsonPath('code', 'shipper_card.already_exists');
    expect(ShipperCard::query()->count())->toBe(1)
        ->and(ActivityLog::query()->where('action', 'shipper_card.requested')->sole()->channel->value)->toBe('api');

    $this->getJson('/api/v1/shipper-card')->assertOk()->assertJsonPath('data.uuid', $first['data']['uuid'])->assertJsonPath('meta.can_request', false);
});

test('carte payante : le paiement passe par POST /payments', function () {
    config(['portail.settings.shipper_card.fee_xof' => 15000]);
    $uuid = $this->postJson('/api/v1/shipper-card', headers: ($this->key)())->assertCreated()
        ->assertJsonPath('data.request.amount_xof', 15000)->assertJsonPath('data.actions.can_pay', true)->json('data.uuid');

    $this->postJson('/api/v1/payments', ['payable_type' => 'shipper_card', 'payable_uuid' => $uuid], ($this->key)())->assertCreated()
        ->assertJsonPath('payment.payable_type', 'shipper_card')->assertJsonPath('payment.amount_xof', 15000);
    $this->getJson('/api/v1/shipper-card')->assertJsonPath('data.payment.status', 'pending')->assertJsonPath('meta.fee_xof', 15000);
});

test('renouvellement : carte active, demande unique, refus d’une carte suspendue', function () {
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['expires_at' => '2027-12-31 23:59:59']);
    $this->getJson('/api/v1/shipper-card')->assertOk()
        ->assertJsonPath('data.number', $card->number)->assertJsonPath('data.status_label', 'Active')->assertJsonPath('data.days_left', 355)
        ->assertJsonPath('data.is_valid', true)->assertJsonPath('data.request', null)->assertJsonPath('data.actions.can_request_renewal', true);

    $this->postJson('/api/v1/shipper-card/renew')->assertStatus(400);
    $key = ($this->key)();
    $this->postJson('/api/v1/shipper-card/renew', headers: $key)->assertOk()
        ->assertJsonPath('data.status', 'active')->assertJsonPath('data.request.kind', 'renewal')->assertJsonPath('data.actions.can_request_renewal', false);
    $this->postJson('/api/v1/shipper-card/renew', headers: $key)->assertOk()->assertHeader('Idempotency-Replayed', 'true');
    $this->postJson('/api/v1/shipper-card/renew', headers: ($this->key)())->assertConflict()->assertJsonPath('code', 'shipper_card.renewal_pending');

    $card->forceFill(['status' => ShipperCardStatus::Suspended, 'requested_at' => null, 'suspension_reason' => 'Motif'])->save();
    $this->getJson('/api/v1/shipper-card')->assertJsonPath('data.suspension_reason', 'Motif')->assertJsonPath('data.is_valid', false);
    $this->postJson('/api/v1/shipper-card/renew', headers: ($this->key)())->assertConflict()->assertJsonPath('code', 'shipper_card.invalid_transition');
});

test('PDF : adresse signée d’une carte valable seulement', function () {
    $card = cardAt(ShipperCardStatus::Pending, $this->organization);
    $this->getJson('/api/v1/shipper-card/pdf')->assertConflict()->assertJsonPath('code', 'shipper_card.no_document');

    $card->forceFill(['status' => ShipperCardStatus::Active, 'number' => 'C/77', 'issued_at' => now(), 'expires_at' => now()->addYear(), 'qr_token' => Str::random(40), 'requested_at' => null])->save();
    $this->getJson('/api/v1/shipper-card/pdf')->assertConflict()->assertJsonPath('code', 'shipper_card.pdf_pending')->assertJsonPath('retry_after', 30);

    app(GenerateShipperCardPdf::class)->handle($card);
    $this->getJson('/api/v1/shipper-card')->assertJsonPath('data.actions.can_download_pdf', true);
    $link = $this->getJson('/api/v1/shipper-card/pdf')->assertOk()->assertJsonStructure(['data' => ['download_url', 'expires_at']])->json('data.download_url');
    $this->get($link)->assertOk()->assertDownload('carte-chargeur-c77.pdf');
    $this->get(str_replace('signature=', 'signature=x', $link))->assertForbidden();

    // Une autre structure : la carte n'existe pas, même avec l'adresse signée.
    asShipper(User::factory()->inOrganization()->create());
    $this->getJson($link)->assertNotFound()->assertJsonPath('code', 'not_found');
    $this->getJson('/api/v1/shipper-card')->assertOk()->assertJsonPath('data', null);
    $this->getJson('/api/v1/shipper-card/pdf')->assertNotFound();
    $this->postJson('/api/v1/shipper-card/renew', headers: ($this->key)())->assertNotFound();
    expect($card->fresh()->requested_at)->toBeNull();
});

test('vérification publique d’une carte, sans jeton d’accès', function () {
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['number' => 'C-77', 'amount_xof' => 15000, 'suspension_reason' => 'interne']);
    $this->flushHeaders();
    app('auth')->forgetGuards();

    $this->getJson("/api/v1/verify/card/{$card->qr_token}")->assertOk()->assertExactJson(['data' => [
        'number' => 'C-77', 'organization_name' => $this->organization->legal_name, 'status' => 'active', 'status_label' => 'Active',
        'status_color' => 'ok', 'is_valid' => true, 'issued_at' => '2027-01-10T09:00:00+00:00', 'expires_at' => $card->expires_at->toIso8601String(),
    ]]);

    $card->forceFill(['status' => ShipperCardStatus::Expired])->save();
    $this->getJson("/api/v1/verify/card/{$card->qr_token}")->assertOk()->assertJsonPath('data.is_valid', false)->assertJsonPath('data.status', 'expired');
    $this->getJson('/api/v1/verify/card/inconnu')->assertNotFound()->assertJsonPath('code', 'not_found');
});

test('demande refusée : statut refused, motif, puis nouvelle demande sur la même carte', function () {
    $uuid = $this->postJson('/api/v1/shipper-card', headers: ($this->key)())->assertCreated()->json('data.uuid');
    app(RefuseShipperCardRequest::class)->handle(ShipperCard::query()->sole(), User::factory()->staff(StaffRole::AccountOfficer)->create(), 'Pièces incomplètes');

    $this->getJson('/api/v1/shipper-card')->assertOk()
        ->assertJsonPath('data.status', 'refused')->assertJsonPath('data.status_label', 'Demande refusée')->assertJsonPath('data.status_color', 'draft')
        ->assertJsonPath('data.refusal_reason', 'Pièces incomplètes')->assertJsonPath('data.request', null)->assertJsonPath('data.number', null)
        ->assertJsonPath('data.actions', ['can_request_renewal' => false, 'can_pay' => false, 'can_download_pdf' => false])
        ->assertJsonPath('meta.can_request', true);

    asShipper(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());
    $this->getJson('/api/v1/shipper-card')->assertOk()->assertJsonPath('meta.can_request', false);
    $this->postJson('/api/v1/shipper-card', headers: ($this->key)())->assertForbidden();

    asShipper($this->owner);
    $this->postJson('/api/v1/shipper-card', headers: ($this->key)())->assertCreated()
        ->assertJsonPath('data.uuid', $uuid)->assertJsonPath('data.status', 'pending')->assertJsonPath('data.refusal_reason', null)
        ->assertJsonPath('data.request.kind', 'first');
    $this->getJson('/api/v1/shipper-card')->assertJsonPath('meta.can_request', false);
    $this->postJson('/api/v1/shipper-card', headers: ($this->key)())->assertConflict()->assertJsonPath('code', 'shipper_card.already_exists');
});

test('renouvellement clos par l’OIC : demande nulle, motif, nouvelle demande possible ; une autre structure ne voit rien', function () {
    $card = cardAt(ShipperCardStatus::Active, $this->organization);
    $this->postJson('/api/v1/shipper-card/renew', headers: ($this->key)())->assertOk()->assertJsonPath('data.request.kind', 'renewal');
    app(CloseShipperCardRenewal::class)->handle($card, User::factory()->staff(StaffRole::AccountOfficer)->create(), 'Doublon');

    $this->getJson('/api/v1/shipper-card')->assertOk()
        ->assertJsonPath('data.status', 'active')->assertJsonPath('data.request', null)->assertJsonPath('data.refusal_reason', 'Doublon')
        ->assertJsonPath('data.actions.can_request_renewal', true);

    $other = Organization::factory()->verified()->create();
    asShipper(User::factory()->inOrganization($other)->create());
    $this->getJson('/api/v1/shipper-card')->assertOk()->assertJsonPath('data', null);
    $this->postJson('/api/v1/shipper-card/renew', headers: ($this->key)())->assertNotFound();
});

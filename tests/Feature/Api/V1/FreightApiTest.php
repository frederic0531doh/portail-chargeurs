<?php

use App\Enums\FreightCapacityStatus;
use App\Enums\FreightOfferStatus;
use App\Enums\FreightProposalStatus;
use App\Enums\OrganizationRole;
use App\Models\ActivityLog;
use App\Models\FreightCapacity;
use App\Models\FreightOffer;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->organization = Organization::factory()->verified()->create(['phone' => '+225 27 00 00 00 01', 'email' => 'contact@chargeur.test']);
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    [$this->carrier, $this->carrierOwner] = carrierWithMember();
    asShipper($this->owner);
    $this->key = fn () => ['Idempotency-Key' => (string) Str::uuid()];
});

test('tous les points d’accès refusent un invité', function (string $method, string $path) {
    $this->flushHeaders();
    app('auth')->forgetGuards();
    $offer = freightOfferAt(FreightOfferStatus::Open, $this->organization);
    $path = strtr($path, [
        '{offer}' => $offer->uuid,
        '{proposal}' => proposalOn($offer, $this->carrier)->uuid,
        '{capacity}' => FreightCapacity::factory()->for($this->carrier)->create()->uuid,
    ]);

    $this->json($method, '/api/v1'.$path)->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
})->with([
    ['GET', '/freight/offers'], ['GET', '/freight/offers/mine'], ['POST', '/freight/offers'], ['GET', '/freight/offers/{offer}'], ['PATCH', '/freight/offers/{offer}'],
    ['POST', '/freight/offers/{offer}/publish'], ['POST', '/freight/offers/{offer}/cancel'], ['POST', '/freight/offers/{offer}/close'],
    ['GET', '/freight/offers/{offer}/proposals'], ['POST', '/freight/offers/{offer}/proposals'], ['GET', '/freight/proposals'],
    ['POST', '/freight/proposals/{proposal}/accept'], ['POST', '/freight/proposals/{proposal}/reject'], ['POST', '/freight/proposals/{proposal}/withdraw'],
    ['GET', '/freight/capacities'], ['GET', '/freight/capacities/mine'], ['POST', '/freight/capacities'], ['GET', '/freight/capacities/{capacity}'], ['POST', '/freight/capacities/{capacity}/close'],
]);

test('une offre, une proposition ou des camions hors de portée n’existent pas', function () {
    $draft = freightOfferAt(FreightOfferStatus::Draft, $this->organization);
    $awarded = freightOfferAt(FreightOfferStatus::Awarded, $this->organization);
    $proposal = proposalOn(freightOfferAt(FreightOfferStatus::Open, $this->organization), $this->carrier);
    $taken = FreightCapacity::factory()->for($this->carrier)->create(['status' => FreightCapacityStatus::Taken]);
    asShipper(User::factory()->inOrganization(Organization::factory()->verified()->carrier()->create())->create());

    foreach ([$draft, $awarded] as $offer) {
        $base = "/api/v1/freight/offers/{$offer->uuid}";
        foreach ([
            fn () => $this->getJson($base), fn () => $this->patchJson($base, ['weight_t' => 'faux']), fn () => $this->postJson("{$base}/publish", headers: ($this->key)()),
            fn () => $this->postJson("{$base}/cancel"), fn () => $this->postJson("{$base}/close"), fn () => $this->getJson("{$base}/proposals"),
            fn () => $this->postJson("{$base}/proposals", ['price_xof' => 1], ($this->key)()),
        ] as $call) {
            $call()->assertNotFound()->assertJsonPath('code', 'not_found');
        }
    }

    foreach (['accept', 'reject', 'withdraw'] as $action) {
        $this->postJson("/api/v1/freight/proposals/{$proposal->uuid}/{$action}", headers: ($this->key)())->assertNotFound();
    }
    $this->getJson("/api/v1/freight/capacities/{$taken->uuid}")->assertNotFound();
    $this->postJson("/api/v1/freight/capacities/{$taken->uuid}/close")->assertNotFound();
    $this->getJson('/api/v1/freight/offers/mine')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/freight/proposals')->assertOk()->assertJsonCount(0, 'data');

    expect($draft->fresh()->status)->toBe(FreightOfferStatus::Draft)->and($proposal->fresh()->status)->toBe(FreightProposalStatus::Pending);
});

test('créer, compléter et publier une offre ; idempotence et transitions impossibles', function () {
    $url = '/api/v1/freight/offers/'.$this->postJson('/api/v1/freight/offers', ['origin' => 'San Pedro', 'status' => 'open', 'awarded_proposal_id' => 1])->assertCreated()
        ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.is_mine', true)->assertJsonPath('data.contact', null)
        ->assertJsonPath('data.organization.uuid', $this->organization->uuid)
        ->assertJsonPath('data.missing_fields', ['destination', 'goods_type', 'weight_t', 'truck_type', 'pickup_date'])
        ->assertJsonPath('data.actions', ['can_edit' => true, 'can_publish' => true, 'can_cancel' => true, 'can_close' => false, 'can_propose' => false, 'can_view_proposals' => true])
        ->assertJsonMissingPath('data.id')->json('data.uuid');
    expect(ActivityLog::query()->where('action', 'freight_offer.created')->sole()->channel->value)->toBe('api');

    $this->postJson("{$url}/publish")->assertStatus(400)->assertJsonPath('code', 'idempotency.key_required');
    $this->postJson("{$url}/publish", headers: ($this->key)())->assertUnprocessable()->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors(['destination', 'pickup_date']);
    $this->patchJson($url, ['truck_type' => 'avion', 'closing_at' => '2026-12-22'])->assertUnprocessable()->assertJsonValidationErrors(['truck_type', 'closing_at']);

    $pickup = now(config('portail.timezone'))->addDays(3)->toDateString();
    $this->patchJson($url, freightInput(['pickup_date' => $pickup, 'closing_at' => $pickup.'T12:00', 'budget_xof' => 750000]))->assertOk()
        ->assertJsonPath('data.missing_fields', [])->assertJsonPath('data.goods', ['type' => 'Ciment en sacs', 'description' => 'Sacs de 50 kg', 'weight_t' => 28])
        ->assertJsonPath('data.truck_type_label', 'Plateau')->assertJsonPath('data.pickup_date', $pickup)->assertJsonPath('data.closing_at', $pickup.'T12:00:00+00:00');

    $key = ($this->key)();
    $first = $this->postJson("{$url}/publish", headers: $key)->assertOk()->assertJsonPath('data.status', 'open')->assertJsonPath('data.status_label', 'Ouverte')->json();
    expect($first['data']['published_at'])->not->toBeNull()
        ->and($this->postJson("{$url}/publish", headers: $key)->assertOk()->assertHeader('Idempotency-Replayed', 'true')->json())->toBe($first);
    $this->postJson("{$url}/publish", headers: ($this->key)())->assertConflict()->assertJsonPath('code', 'freight.invalid_transition');
    $this->patchJson($url, ['origin' => 'Man'])->assertConflict()->assertJsonPath('code', 'freight.not_editable');
    $this->postJson("{$url}/close")->assertConflict()->assertJsonPath('code', 'freight.invalid_transition');
    $this->postJson("{$url}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
});

test('un simple agent prépare un brouillon sans publier ; X-Organization et client_uuid protègent une reprise', function () {
    asShipper(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());
    $uuid = (string) Str::uuid();
    $url = '/api/v1/freight/offers/'.$this->postJson('/api/v1/freight/offers', [...freightInput(), 'client_uuid' => $uuid])->assertCreated()
        ->assertJsonPath('data.actions.can_publish', false)->json('data.uuid');
    $this->postJson('/api/v1/freight/offers', ['client_uuid' => strtoupper($uuid), 'origin' => 'Daloa'])->assertOk()->assertJsonPath('data.route.origin', 'San Pedro');
    $this->postJson("{$url}/publish", headers: ($this->key)())->assertForbidden()->assertJsonPath('code', 'auth.forbidden');

    foreach (['getJson' => ['/api/v1/freight/offers'], 'postJson' => ['/api/v1/freight/offers', []]] as $method => $arguments) {
        $this->{$method}(...[...$arguments, ['X-Organization' => (string) Str::uuid()]])->assertConflict()->assertJsonPath('code', 'organization.not_active');
    }
    expect(FreightOffer::query()->count())->toBe(1);
});

test('place de marché : offres ouvertes, filtres, coordonnées selon la vérification, nombre de requêtes', function () {
    $mine = freightOfferAt(FreightOfferStatus::Open, $this->organization, ['origin' => 'Abidjan', 'destination' => 'Bouaké', 'published_at' => now()->subHour()]);
    $other = Organization::factory()->verified()->create(['phone' => '+225 27 00 00 00 02', 'city' => 'San Pedro']);
    $cocoa = freightOfferAt(FreightOfferStatus::Open, $other, ['goods_type' => 'Cacao en sacs', 'truck_type' => 'tipper', 'pickup_date' => now()->addDays(10)]);
    freightOfferAt(FreightOfferStatus::Draft, $other);
    freightOfferAt(FreightOfferStatus::Open, $other, ['closing_at' => now()->subMinute()]);
    freightOfferAt(FreightOfferStatus::Open, Organization::factory()->create()); // structure non vérifiée
    proposalOn($cocoa, $this->carrier);
    proposalOn($cocoa, carrierWithMember()[0], ['status' => FreightProposalStatus::Withdrawn]);
    $references = fn (string $query) => collect($this->getJson('/api/v1/freight/offers?'.$query)->assertOk()->json('data'))->pluck('uuid')->all();

    expect($references(''))->toBe([$cocoa->uuid, $mine->uuid])->and($references('sort=published_at'))->toBe([$mine->uuid, $cocoa->uuid])
        ->and($references('filter[goods]=cacao'))->toBe([$cocoa->uuid])->and($references('filter[origin]=abid'))->toBe([$mine->uuid])
        ->and($references('filter[truck_type]=tipper'))->toBe([$cocoa->uuid])->and($references('filter[date]='.now()->addDays(8)->toDateString()))->toBe([$cocoa->uuid]);

    $this->getJson('/api/v1/freight/offers')->assertJsonPath('data.0.is_mine', false)->assertJsonPath('data.0.organization', null)->assertJsonPath('data.0.client_uuid', null)
        ->assertJsonPath('data.0.contact', ['legal_name' => $other->legal_name, 'phone' => '+225 27 00 00 00 02', 'email' => null, 'city' => 'San Pedro'])
        ->assertJsonPath('data.0.proposals_count', 1)->assertJsonPath('data.0.actions.can_propose', false)->assertJsonPath('data.1.contact', null);

    foreach (['filter[truck_type]=avion', 'filter[date]=demain', 'sort=reference', 'page[size]=101'] as $bad) {
        $this->getJson('/api/v1/freight/offers?'.$bad)->assertUnprocessable();
    }

    // Un transporteur vérifié peut proposer, sauf s'il a déjà une proposition en attente.
    asShipper($this->carrierOwner);
    $this->getJson('/api/v1/freight/offers')->assertJsonPath('data.0.actions.can_propose', false)->assertJsonPath('data.1.actions.can_propose', true);

    // Structure active non vérifiée : place de marché lisible, coordonnées masquées.
    asShipper(User::factory()->inOrganization(Organization::factory()->create())->create());
    $this->getJson('/api/v1/freight/offers')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.contact', null);
    $this->getJson("/api/v1/freight/offers/{$cocoa->uuid}")->assertOk()->assertJsonPath('data.contact', null)->assertJsonPath('data.my_proposal', null);

    $count = function () {
        asShipper($this->carrierOwner->fresh());
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/v1/freight/offers')->assertOk();

        return count(DB::getQueryLog());
    };
    $few = $count();
    foreach (range(1, 5) as $i) {
        proposalOn(freightOfferAt(FreightOfferStatus::Open, Organization::factory()->verified()->create()), carrierWithMember()[0]);
    }
    expect($count())->toBe($few);
});

test('proposer, comparer, accepter : les autres propositions sont refusées', function () {
    $offer = freightOfferAt(FreightOfferStatus::Open, $this->organization);
    $url = "/api/v1/freight/offers/{$offer->uuid}/proposals";
    [$other, $otherOwner] = carrierWithMember();

    // Le chargeur lui-même (importateur) ne propose pas.
    $this->postJson($url, ['price_xof' => 100], ($this->key)())->assertForbidden();

    asShipper($this->carrierOwner);
    $this->postJson($url, headers: ($this->key)())->assertUnprocessable()->assertJsonValidationErrors('price_xof');
    $key = ($this->key)();
    $created = $this->postJson($url, ['price_xof' => 450000, 'trucks_count' => 2, 'message' => 'Disponible'], $key)->assertCreated()
        ->assertJsonPath('data.is_mine', true)->assertJsonPath('data.carrier', null)->assertJsonPath('data.offer.reference', $offer->reference)
        ->assertJsonPath('data.actions', ['can_accept' => false, 'can_reject' => false, 'can_withdraw' => true])->json();
    expect($this->postJson($url, ['price_xof' => 450000, 'trucks_count' => 2, 'message' => 'Disponible'], $key)->assertCreated()->assertHeader('Idempotency-Replayed', 'true')->json())->toBe($created);
    $this->postJson($url, ['price_xof' => 1], ($this->key)())->assertConflict()->assertJsonPath('code', 'freight.proposal_exists');
    $this->getJson("/api/v1/freight/offers/{$offer->uuid}")->assertOk()->assertJsonPath('data.my_proposal.uuid', $created['data']['uuid'])
        ->assertJsonPath('data.actions.can_propose', false)->assertJsonPath('data.actions.can_view_proposals', false);
    $this->getJson('/api/v1/freight/proposals?filter[status]=pending')->assertOk()->assertJsonCount(1, 'data');

    asShipper($otherOwner);
    $second = $this->postJson($url, ['price_xof' => 400000], ($this->key)())->assertCreated()->json('data.uuid');
    $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $second);
    $this->postJson("/api/v1/freight/proposals/{$created['data']['uuid']}/withdraw")->assertNotFound();

    asShipper($this->owner);
    $this->getJson($url)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.1.carrier.legal_name', $this->carrier->legal_name)
        ->assertJsonPath('data.1.actions', ['can_accept' => true, 'can_reject' => true, 'can_withdraw' => false]);
    $this->postJson("/api/v1/freight/proposals/{$created['data']['uuid']}/withdraw")->assertForbidden();
    $this->postJson("/api/v1/freight/proposals/{$second}/reject")->assertOk()->assertJsonPath('data.status', 'rejected');
    $this->postJson("/api/v1/freight/proposals/{$second}/reject")->assertConflict()->assertJsonPath('code', 'freight.invalid_transition');

    $accept = "/api/v1/freight/proposals/{$created['data']['uuid']}/accept";
    $this->postJson($accept)->assertStatus(400);
    $key = ($this->key)();
    $this->postJson($accept, headers: $key)->assertOk()->assertJsonPath('data.status', 'accepted');
    $this->postJson($accept, headers: $key)->assertOk()->assertHeader('Idempotency-Replayed', 'true');
    $this->postJson($accept, headers: ($this->key)())->assertConflict()->assertJsonPath('code', 'freight.invalid_transition');

    $this->getJson("/api/v1/freight/offers/{$offer->uuid}")->assertJsonPath('data.status', 'awarded')
        ->assertJsonPath('data.awarded_proposal.uuid', $created['data']['uuid'])->assertJsonPath('data.actions.can_close', true);
    $this->postJson("/api/v1/freight/offers/{$offer->uuid}/close")->assertOk()->assertJsonPath('data.status', 'closed');

    // Le transporteur retenu lit toujours l'offre et la proposition retenue ; l'autre aussi, sans la proposition retenue.
    asShipper($this->carrierOwner);
    $this->getJson("/api/v1/freight/offers/{$offer->uuid}")->assertOk()->assertJsonPath('data.awarded_proposal.price_xof', 450000);
    asShipper($otherOwner);
    $this->getJson("/api/v1/freight/offers/{$offer->uuid}")->assertOk()->assertJsonPath('data.awarded_proposal', null)->assertJsonPath('data.my_proposal.status', 'rejected');
});

test('offre close ou de sa propre structure : 409', function () {
    $this->organization->forceFill(['profile' => 'carrier'])->save();
    asShipper($this->owner->fresh());
    $own = freightOfferAt(FreightOfferStatus::Open, $this->organization);
    $this->postJson("/api/v1/freight/offers/{$own->uuid}/proposals", ['price_xof' => 1], ($this->key)())->assertConflict()->assertJsonPath('code', 'freight.own_offer');

    $closing = freightOfferAt(FreightOfferStatus::Open, Organization::factory()->verified()->create(), ['closing_at' => now()->addMinute()]);
    $proposal = proposalOn($closing, $this->carrier);
    $this->travel(2)->minutes();
    $this->postJson("/api/v1/freight/proposals/{$proposal->uuid}/withdraw")->assertNotFound(); // offre hors place de marché, structure étrangère
    asShipper($this->carrierOwner);
    $this->postJson("/api/v1/freight/offers/{$closing->uuid}/proposals", ['price_xof' => 1], ($this->key)())->assertConflict()->assertJsonPath('code', 'freight.offer_closed');
});

test('camions disponibles : publication, place de marché, mes annonces, fin', function () {
    $today = now(config('portail.timezone'))->toDateString();
    $input = ['origin' => 'Bouaké', 'destination' => 'Abidjan', 'truck_type' => 'container_carrier', 'capacity_t' => 40, 'trucks_count' => 2, 'available_from' => $today];

    $this->postJson('/api/v1/freight/capacities', $input, ($this->key)())->assertForbidden(); // importateur

    asShipper($this->carrierOwner);
    $this->postJson('/api/v1/freight/capacities', $input)->assertStatus(400);
    $this->postJson('/api/v1/freight/capacities', [...$input, 'available_from' => now()->subDays(2)->toDateString(), 'capacity_t' => 0], ($this->key)())
        ->assertUnprocessable()->assertJsonValidationErrors(['available_from', 'capacity_t']);
    $uuid = $this->postJson('/api/v1/freight/capacities', [...$input, 'status' => 'taken', 'organization_id' => 1], ($this->key)())->assertCreated()
        ->assertJsonPath('data.status', 'open')->assertJsonPath('data.is_mine', true)->assertJsonPath('data.truck_type_label', 'Porte-conteneur')
        ->assertJsonPath('data.available_from', $today)->assertJsonPath('data.actions.can_close', true)->json('data.uuid');

    FreightCapacity::factory()->create(['origin' => 'San Pedro', 'truck_type' => 'tipper', 'available_from' => now()->addDays(5)]);
    FreightCapacity::factory()->for(Organization::factory()->carrier()->create())->create(); // non vérifiée
    FreightCapacity::factory()->create(['status' => FreightCapacityStatus::Taken]);
    $origins = fn (string $query) => collect($this->getJson('/api/v1/freight/capacities?'.$query)->assertOk()->json('data'))->pluck('route.origin')->all();
    expect($origins(''))->toBe(['Bouaké', 'San Pedro'])->and($origins('filter[truck_type]=tipper'))->toBe(['San Pedro'])
        ->and($origins('filter[date]='.$today))->toBe(['Bouaké'])->and($origins('filter[destination]=abidjan'))->toBe(['Bouaké']);

    asShipper($this->owner);
    $this->getJson("/api/v1/freight/capacities/{$uuid}")->assertOk()->assertJsonPath('data.is_mine', false)->assertJsonPath('data.organization', null)
        ->assertJsonPath('data.contact.legal_name', $this->carrier->legal_name)->assertJsonPath('data.actions.can_close', false);
    $this->postJson("/api/v1/freight/capacities/{$uuid}/close")->assertNotFound(); // lisible sur la place de marché, mais pas à elle

    asShipper($this->carrierOwner);
    $this->getJson('/api/v1/freight/capacities/mine?filter[status]=open')->assertOk()->assertJsonCount(1, 'data');
    $this->postJson("/api/v1/freight/capacities/{$uuid}/close")->assertOk()->assertJsonPath('data.status', 'taken')->assertJsonPath('data.status_label', 'Réservé');
    $this->postJson("/api/v1/freight/capacities/{$uuid}/close")->assertConflict()->assertJsonPath('code', 'freight.invalid_transition');
    $this->getJson('/api/v1/freight/capacities/mine?filter[status]=taken')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/freight/capacities/mine?filter[status]=parti')->assertUnprocessable();
});

test('/me indique si la structure active peut proposer des camions', function () {
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.can.publish_freight', true)->assertJsonPath('data.can.propose_freight', false);
    asShipper($this->carrierOwner);
    $this->getJson('/api/v1/me')->assertJsonPath('data.can.propose_freight', true);
});

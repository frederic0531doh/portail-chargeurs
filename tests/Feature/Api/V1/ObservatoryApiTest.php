<?php

use App\Models\Indicator;
use App\Models\ObservatoryPublication;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    Storage::disk('private')->put('observatory/a.pdf', PDF_BYTES);
    $this->withHeader('Accept-Language', 'fr');
    $this->public = ObservatoryPublication::factory()->create([
        'title_fr' => 'Bulletin de décembre', 'title_en' => 'December bulletin', 'path' => 'observatory/a.pdf',
        'mime_type' => 'application/pdf', 'size' => strlen(PDF_BYTES), 'published_at' => '2027-01-05', 'is_public' => true,
    ]);
    $this->reserved = ObservatoryPublication::factory()->create(['kind' => 'study', 'path' => 'observatory/a.pdf', 'published_at' => '2027-01-08', 'is_public' => false]);
    ObservatoryPublication::factory()->create(['is_published' => false]);
});

test('publications sans jeton : publiques seulement, forme de la ressource, téléchargement signé', function () {
    $response = $this->getJson('/api/v1/observatory/publications')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.uuid', $this->public->uuid)
        ->assertJsonPath('data.0.title', 'Bulletin de décembre')
        ->assertJsonPath('data.0.kind_label', 'Bulletin')
        ->assertJsonPath('data.0.is_public', true)
        ->assertJsonPath('data.0.published_at', '2027-01-05T00:00:00+00:00')
        ->assertJsonPath('data.0.file', ['mime_type' => 'application/pdf', 'size' => strlen(PDF_BYTES)])
        ->assertJsonMissingPath('data.0.path')->assertJsonStructure(['data', 'links', 'meta']);

    $this->get($response->json('data.0.download_url'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('api.v1.observatory.publications.download', $this->public))->assertForbidden(); // sans signature

    $reservedLink = url()->temporarySignedRoute('api.v1.observatory.publications.download', now()->addMinutes(15), ['publication' => $this->reserved->uuid]);
    $this->get($reservedLink)->assertNotFound();
});

test('publications avec un jeton de chargeur : réservées comprises, filtre et tri', function () {
    $user = User::factory()->inOrganization(Organization::factory()->verified()->create())->create();
    asShipper($user);

    $response = $this->getJson('/api/v1/observatory/publications')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.uuid', $this->reserved->uuid)->assertJsonPath('data.0.is_public', false);
    $this->getJson('/api/v1/observatory/publications?filter[kind]=bulletin')->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $this->public->uuid);
    $this->getJson('/api/v1/observatory/publications?sort=published_at')->assertJsonPath('data.0.uuid', $this->public->uuid);
    $this->getJson('/api/v1/observatory/publications?filter[kind]=memo')->assertUnprocessable();

    $this->get($response->json('data.0.download_url'))->assertOk();

    // E-mail non vérifié : publications publiques seulement.
    asShipper(User::factory()->unverified()->inOrganization(Organization::factory()->create())->create());
    $this->getJson('/api/v1/observatory/publications')->assertJsonCount(1, 'data');
});

test('indicateurs : séries par mode et indicateur, filtres, valeurs numériques', function () {
    Indicator::factory()->create(['mode' => 'road', 'key' => 'camions', 'label_fr' => 'Camions', 'label_en' => 'Trucks', 'unit' => 'u', 'source' => 'OIC', 'period' => '2026-10', 'value' => 2.5]);
    Indicator::factory()->create(['mode' => 'road', 'key' => 'camions', 'label_fr' => 'Camions', 'period' => '2026-09', 'value' => 1]);
    Indicator::factory()->create(['mode' => 'port', 'key' => 'evp', 'label_fr' => 'EVP', 'period' => '2026-10', 'value' => 3]);

    $this->getJson('/api/v1/observatory/indicators')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.1', [
            'mode' => 'road', 'key' => 'camions', 'label' => 'Camions', 'unit' => 'u', 'source' => 'OIC',
            'points' => [['period' => '2026-09', 'value' => 1], ['period' => '2026-10', 'value' => 2.5]],
            'mode_label' => 'Routier',
        ]);

    $this->getJson('/api/v1/observatory/indicators?filter[mode]=road&filter[to]=2026-09')->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.points', [['period' => '2026-09', 'value' => 1]]);
    $this->withHeader('Accept-Language', 'en')->getJson('/api/v1/observatory/indicators?filter[key]=camions')->assertJsonPath('data.0.label', 'Trucks');
    $this->getJson('/api/v1/observatory/indicators?filter[mode]=air')->assertUnprocessable()->assertJsonPath('code', 'validation.failed');
    $this->getJson('/api/v1/observatory/indicators?filter[from]=2026-1')->assertUnprocessable();
});

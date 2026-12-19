<?php

use App\Enums\BscStatus;
use App\Enums\ConvoyStatus;
use App\Models\BscRequest;
use App\Models\Convoy;
use App\Models\Faq;
use App\Models\FieldRequest;
use App\Models\Organization;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->travelTo('2026-12-19 10:00:00'));

test('le tableau de bord donne les mêmes chiffres que l’espace web', function () {
    $this->withoutVite();
    $this->seed([CatalogSeeder::class, DemoSeeder::class]);
    $user = User::query()->where('email', 'aminata.kone@societe-demo.example')->sole();
    asShipper($user);

    $data = $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonCount(5, 'data.recent_files')->assertJsonCount(2, 'data.active_convoys')
        ->assertJsonPath('data.card.number', null)->assertJsonPath('data.active_convoys.0.is_live', false)->json('data');

    $html = $this->actingAs($user, 'web')->get('/espace')->assertOk()->getContent();
    foreach ($data['recent_files'] as $file) {
        expect($html)->toContain($file['reference'], $file['status_label']);
    }

    preg_match_all('~<span class="v">(\d+)</span>~', $html, $found);
    expect(array_map(intval(...), array_slice($found[1], 0, 4)))->toBe([
        $data['counters']['bsc_pending'], $data['counters']['dut_issued_this_month'], $data['counters']['convoys_active'], $data['counters']['field_requests_pending'],
    ]);
});

test('rien d’une autre structure dans le tableau de bord ni la recherche', function () {
    $other = Organization::factory()->verified()->create();
    BscRequest::factory()->for($other)->create(['goods_description' => 'Cacao'])->forceFill(['status' => BscStatus::Submitted])->save();
    Convoy::factory()->for($other)->create(['origin' => 'Cacao'])->forceFill(['status' => ConvoyStatus::EnRoute])->save();
    FieldRequest::factory()->for($other)->create();
    asShipper(User::factory()->inOrganization()->create());

    $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.counters.bsc_pending', 0)->assertJsonPath('data.counters.convoys_active', 0)
        ->assertJsonPath('data.recent_files', [])->assertJsonPath('data.active_convoys', [])->assertJsonPath('data.card', null);
    $this->getJson('/api/v1/search?q=cacao')->assertOk()->assertJsonCount(0, 'data');
});

test('la recherche trouve par référence ou objet et signale une liste incomplète', function () {
    $user = User::factory()->inOrganization()->create();
    BscRequest::factory()->count(21)->for($user->currentOrganization())->create(['goods_description' => 'Riz 5%']);
    Convoy::factory()->for($user->currentOrganization())->create(['origin' => 'Man', 'destination' => 'Daloa']);
    asShipper($user);

    $this->getJson('/api/v1/search?q=riz')->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('meta.truncated', true);
    $this->getJson('/api/v1/search?q='.urlencode('daloa'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.type', 'convoy')->assertJsonPath('meta.truncated', false);
    $this->getJson('/api/v1/search')->assertUnprocessable()->assertJsonValidationErrors('q');
    $this->getJson('/api/v1/search?q[]=x')->assertUnprocessable();
});

test('/services/{slug} masque les questions incomplètes, dans la langue demandée', function () {
    $service = Service::factory()->create(['slug' => 'test']);
    foreach ([
        ['Complète ?', 'Oui.', null], ['Sans réponse ?', '', null], ['Tarif ?', '[Tarif à préciser par l’OIC]', null],
        ['Partielle ?', 'Au centre [adresse].', null], ['Traduite à moitié ?', 'Oui.', '[to be provided]'],
    ] as $i => [$question, $answer, $english]) {
        Faq::factory()->for($service)->create(['question_fr' => $question, 'answer_fr' => $answer, 'answer_en' => $english, 'is_published' => true, 'position' => $i]);
    }
    $questions = fn (string $locale) => array_column($this->getJson('/api/v1/services/test', ['Accept-Language' => $locale])->assertOk()->json('data.faqs'), 'question');

    expect($questions('fr'))->toBe(['Complète ?', 'Traduite à moitié ?'])->and($questions('en'))->toBe(['Complète ?']);
});

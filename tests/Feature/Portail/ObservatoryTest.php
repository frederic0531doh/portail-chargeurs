<?php

use App\Enums\PublicationKind;
use App\Enums\TransportMode;
use App\Models\Indicator;
use App\Models\ObservatoryPublication;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const OTL_URL = 'http://localhost/espace/carte';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    $this->organization = Organization::factory()->verified()->create();
    $this->actingAs(User::factory()->inOrganization($this->organization)->create());
});

test('publications : publiques et réservées pour le chargeur, jamais non publiées ni à paraître', function () {
    Storage::disk('private')->put('observatory/bulletin.pdf', '%PDF-1.4');
    $public = ObservatoryPublication::factory()->create([
        'title_fr' => 'Bulletin trimestriel du fret', 'summary_fr' => 'Volumes du quatrième trimestre.', 'published_at' => '2026-12-20 10:00:00',
        'size' => 1258291, 'path' => 'observatory/bulletin.pdf',
    ]);
    ObservatoryPublication::factory()->create(['kind' => PublicationKind::Study, 'title_fr' => 'Étude coûts et délais', 'published_at' => '2026-12-01 10:00:00', 'is_public' => false]);
    ObservatoryPublication::factory()->create(['title_fr' => 'Rapport en préparation', 'is_published' => false]);
    ObservatoryPublication::factory()->create(['title_fr' => 'Bulletin à paraître', 'published_at' => '2027-02-01 10:00:00']);

    $this->get(OTL_URL)->assertOk()
        ->assertSeeInOrder(['Observatoire des Transports et de la Logistique', 'Bulletin trimestriel du fret', 'Volumes du quatrième trimestre.', "Bulletin · 20 déc. 2026 · PDF · 1,2\u{00A0}Mo"])
        ->assertSeeInOrder(['Étude coûts et délais', 'Étude · 1 déc. 2026 · PDF · Réservée aux chargeurs'])
        ->assertSee('href="'.route('observatory.publications.download', $public).'"', false)
        ->assertDontSee('Rapport en préparation')->assertDontSee('Bulletin à paraître');

    $this->get(route('observatory.publications.download', $public))->assertOk()->assertDownload('bulletin-trimestriel-du-fret.pdf');
});

test('publications : état vide sans publication visible', function () {
    ObservatoryPublication::factory()->create(['title_fr' => 'Rapport en préparation', 'is_published' => false]);

    $this->get(OTL_URL)->assertOk()->assertSee('Aucune publication pour l’instant')->assertDontSee('Rapport en préparation');
});

test('indicateurs : dernière valeur de chaque série par mode, avec unité, période et source', function () {
    Indicator::factory()->create(['mode' => TransportMode::Port, 'key' => 'trafic', 'label_fr' => 'Trafic du port d’Abidjan', 'period' => '2026-10', 'value' => 1500, 'unit' => 'kt', 'source' => 'PAA']);
    Indicator::factory()->create(['mode' => TransportMode::Port, 'key' => 'trafic', 'label_fr' => 'Trafic du port d’Abidjan', 'period' => '2026-11', 'value' => 1834.25, 'unit' => 'kt', 'source' => 'PAA']);
    Indicator::factory()->create(['mode' => TransportMode::Maritime, 'key' => 'fret', 'label_fr' => 'Taux de fret Asie', 'period' => '2026-11', 'value' => 2100, 'unit' => 'USD/EVP']);

    $this->get(OTL_URL)->assertOk()
        ->assertSeeInOrder(['Indicateurs clés du transport', 'Maritime', 'Taux de fret Asie', "2\u{00A0}100&nbsp;USD/EVP", 'novembre 2026'], false)
        ->assertSeeInOrder(['Portuaire', 'Trafic du port d’Abidjan', "1\u{00A0}834,25&nbsp;kt", "novembre 2026 · Source\u{00A0}: PAA"], false)
        ->assertDontSee("1\u{00A0}500")->assertDontSee('Routier')->assertDontSee('Aucun indicateur publié');

    $this->get('http://localhost/en/espace/carte')->assertSee('1,834.25')->assertSee('November 2026');
});

test('indicateurs : état vide, sans valeur inventée', function () {
    $this->get(OTL_URL)->assertOk()->assertSee('Indicateurs clés du transport')->assertSee('Aucun indicateur publié pour l’instant.')
        ->assertDontSee('cc-value"', false);
});

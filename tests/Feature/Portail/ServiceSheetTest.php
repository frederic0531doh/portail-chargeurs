<?php

use App\Enums\ServiceCategory;
use App\Enums\StaffRole;
use App\Models\Document;
use App\Models\Faq;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const FICHES = 'http://localhost/services/';

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('public');
    $this->seed(CatalogSeeder::class);
});

// Fiche et écran correspondant de l'espace chargeur.
dataset('services', [
    ['bsc', '/espace/bsc'], ['dut', '/espace/dut'], ['fret', '/espace/fret'], ['geolocalisation', '/espace/convois'],
    ['parcs', '/espace/terrain/parcs'], ['entrepot-sous-douane', '/espace/terrain/entrepot'], ['transit', '/espace/terrain/transit'], ['escorte', '/espace/terrain/escorte'],
    ['sysanev', '/espace/carte#sysanev'], ['carte-chargeur', '/espace/carte'], ['seminaires', '/espace/seminaires'], ['observatoire', '/espace/carte#observatoire'],
]);

test('chaque fiche répond en français et en anglais, avec son titre et sa description', function (string $slug, string $space) {
    $service = Service::firstWhere('slug', $slug);

    foreach (['' => 'fr', '/en' => 'en'] as $prefix => $locale) {
        $html = $this->get("http://localhost{$prefix}/services/{$slug}")->assertOk()->assertSee('<html lang="'.$locale.'">', false)
            ->assertSee('<title>'.e($service->title_fr.' — '.__('portail.name', locale: $locale)).'</title>', false)
            ->assertSee('<meta name="description" content="'.e($service->summary_fr).'">', false)
            ->assertSee('href="http://localhost'.$prefix.$space.'"', false)
            ->assertDontSee('href="#"', false)->assertDontSee('portail.service')->assertDontSee('provisoire')->getContent();

        expect(preg_match('/<h1([^>]*)>/', $html, $h1))->toBe(1)
            ->and(str_contains($h1[1], 'lang="fr"'))->toBe($locale === 'en')
            ->and(substr_count($html, '<h1'))->toBe(1)
            ->and($html)->toContain('[à fournir]'); // tarif et délai
    }
})->with('services');

test('les titres et les descriptions des fiches sont tous différents', function () {
    $heads = Service::published()->pluck('slug')->map(function (string $slug) {
        preg_match('/<title>(.*?)<\/title>.*?name="description" content="(.*?)"/s', $this->get(FICHES.$slug)->getContent(), $match);

        return [$match[1], $match[2]];
    });

    expect($heads->pluck(0)->unique())->toHaveCount(12)->and($heads->pluck(1)->unique())->toHaveCount(12);
});

test('la fiche BSC reprend les rubriques de la maquette, dans l’ordre', function () {
    $this->get(FICHES.'bsc')->assertSeeInOrder([
        'Accueil', 'aria-current="page"', 'BSC en ligne', 'Plateforme en ligne · BSC', 'BSC en ligne — Bordereau de Suivi de Cargaison',
        'Arrimé au GUCE depuis le 18 septembre 2020', 'Disponible 24 h/24, 7 j/7', 'Délai :', '[à fournir]', 'Coût :', '[à fournir]', 'Service en ligne 24 h/24',
        'À quoi sert le BSC', 'Obtention en ligne, sans déplacement',
        'Qui est concerné', '>Importateurs<', '>Exportateurs<', '>Transitaires et commissionnaires en douane<', '>[Autres profils à confirmer]<',
        'Comment l’obtenir', '01', 'Créer votre compte chargeur', 'st--info', 'Sans compte', '05', 'Recevoir votre BSC', 'st--draft', 'Compte requis',
        'Pièces à fournir', 'Connaissement (Bill of Lading)', '[Autres pièces à confirmer par l’OIC]',
        'Questions fréquentes', 'aria-expanded="true"', 'Puis-je faire ma demande sans compte ?', 'aria-expanded="false"', 'Comment suivre l’état de ma demande ?',
        'Compte chargeur requis', 'Faire une demande de BSC', 'Se connecter et demander', 'Créer un compte chargeur',
        'Documents à télécharger', 'Aucun document disponible', 'Une question ?', '+225 27 21 25 99 33', 'Nous contacter',
        'Autres plateformes en ligne', 'DUT en ligne', 'Bourse de Fret électronique', 'Géolocalisation des convois', 'SYSANEV',
    ], false)->assertDontSee('Informations à venir')->assertDontSee('Quel est le coût du BSC ?')->assertDontSee('Que faire en cas d’erreur sur un BSC validé ?');
});

test('une rubrique attendue de l’OIC est citée une seule fois, sans titre vide', function () {
    $this->get(FICHES.'transit')->assertSee('Informations à venir')
        ->assertSee('Présentation détaillée, public concerné, marche à suivre, pièces à fournir')
        ->assertDontSee('id="etapes"', false)->assertDontSee('id="pieces"', false)->assertDontSee('id="public"', false)->assertDontSee('id="questions"', false)
        ->assertDontSee('par l’OIC]')->assertDontSee('Documents à télécharger');

    $service = Service::firstWhere('slug', 'transit');
    $service->update(['body_fr' => "Premier paragraphe.\nSecond.", 'audience_fr' => 'Toute entreprise, quelle que soit sa taille.']);
    $service->steps()->update(['title_fr' => 'Déposer la demande']);
    Faq::factory()->for($service)->create(['question_fr' => 'Question publiée ?']);
    Faq::factory()->for($service)->create(['question_fr' => 'Question masquée ?', 'is_published' => false]);

    $this->get(FICHES.'transit')->assertSee('Second.')->assertSee('Toute entreprise, quelle que soit sa taille.')->assertSee('Déposer la demande')
        ->assertSee('Question publiée ?')->assertDontSee('Question masquée ?')
        ->assertSeeInOrder(['Informations à venir', 'Pièces à fournir', '[à fournir]'])->assertDontSee('public concerné');
});

test('une question sans réponse complète est masquée, et reparaît quand la réponse est saisie', function (?string $question, ?string $answer) {
    $service = Service::firstWhere('slug', 'transit');
    $faq = Faq::factory()->for($service)->create(['question_fr' => $question, 'answer_fr' => $answer]);
    $pages = ['/services/transit', '/en/services/transit', '/aide', '/en/aide'];

    foreach ($pages as $page) {
        $this->get('http://localhost'.$page)->assertOk()->assertDontSee('Combien coûte')->assertDontSee('Le tarif est')->assertDontSee('id="faq-transit-0"', false);
    }
    $this->get(FICHES.'transit')->assertDontSee('id="questions"', false)->assertDontSee('Questions fréquentes')->assertDontSee('ep-acc-btn', false);

    $faq->update(['question_fr' => 'Combien coûte un transit ?', 'answer_fr' => 'Le tarif est affiché au guichet.']);
    foreach ($pages as $page) {
        $this->get('http://localhost'.$page)->assertOk()->assertSee('Combien coûte un transit ?')->assertSee('Le tarif est affiché au guichet.');
    }
})->with([
    'réponse vide' => ['Combien coûte un transit ?', ''],
    'réponse blanche' => ['Combien coûte un transit ?', "  \n "],
    'réponse à fournir' => ['Combien coûte un transit ?', '[à fournir]'],
    'passage entre crochets' => ['Combien coûte un transit ?', 'Le tarif est de [montant à préciser par l’OIC] par camion.'],
    'question incomplète' => ['Combien coûte [service à préciser] ?', 'Le tarif est affiché au guichet.'],
]);

test('en anglais, une traduction incomplète masque la question sans toucher à la version française', function () {
    Faq::factory()->for(Service::firstWhere('slug', 'transit'))->create([
        'question_fr' => 'Question complète ?', 'answer_fr' => 'Réponse complète.', 'question_en' => 'Complete question?', 'answer_en' => '[to be provided]',
    ]);

    foreach (['/services/transit', '/aide'] as $page) {
        $this->get('http://localhost'.$page)->assertSee('Question complète ?');
        $this->get('http://localhost/en'.$page)->assertDontSee('Complete question?')->assertDontSee('to be provided');
    }
});

test('un service sans aucun contenu ne provoque pas d’erreur', function () {
    Service::factory()->create(['slug' => 'nouveau', 'title_fr' => 'Nouveau service', 'summary_fr' => null, 'icon' => 'inconnue']);

    $this->get(FICHES.'nouveau')->assertOk()->assertSee('Nouveau service')->assertSee('Accéder à ce service')
        ->assertSee('href="http://localhost/espace"', false)->assertDontSee('name="description"', false);
});

test('en anglais, un contenu traduit est affiché et le reste garde lang="fr"', function () {
    $service = Service::firstWhere('slug', 'bsc');
    $service->update(['title_en' => 'BSC online — Cargo Tracking Note', 'audience_en' => 'Importers, exporters']);
    $service->faqs()->first()->update(['question_en' => 'Can I apply without an account?']);

    $html = $this->get('http://localhost/en/services/bsc')->assertSee('<h1 class="sv-h1">BSC online — Cargo Tracking Note</h1>', false)
        ->assertSee('>Exporters<', false)->assertSee('<p lang="fr" class="sv-lead">', false)
        ->assertSee('<span lang="fr">Comment suivre l’état de ma demande ?</span>', false)
        ->assertSee('What the BSC is for')->assertSee('Other online platforms')->getContent();

    expect($html)->toMatch('/<span aria-current="page"\s*>BSC online<\/span>/')->toMatch('/<span\s*>Can I apply without an account\?<\/span>/');
});

test('un service dépublié ou supprimé est introuvable partout', function (string $case) {
    $service = Service::firstWhere('slug', 'bsc');
    $case === 'supprimé' ? $service->delete() : $service->update(['is_published' => false]);

    foreach (['', '/en'] as $prefix) {
        $this->get("http://localhost{$prefix}/services/bsc")->assertNotFound()->assertDontSee('Bordereau de Suivi');
        foreach (['/', '/?q=bsc', '/services/dut', '/aide'] as $page) {
            $this->get("http://localhost{$prefix}{$page}")->assertOk()->assertDontSee('/services/bsc"', false);
        }
    }
    $this->get(FICHES.'inconnu')->assertNotFound()->assertSee('Page introuvable');
})->with(['dépublié', 'supprimé']);

test('un service ajouté en base a sa fiche et rejoint les menus', function () {
    Service::factory()->create(['slug' => 'nouveau', 'title_fr' => 'Nouveau — détail', 'category' => ServiceCategory::Field, 'position' => 13]);

    $this->get(FICHES.'nouveau')->assertOk()->assertSee('Service de terrain · ')->assertSee('Autres services de terrain');
    $html = $this->get(FICHES.'parcs')->assertOk()->getContent();
    expect(substr_count($html, 'href="http://localhost/services/nouveau"'))->toBe(2) // autres services et pied de page
        ->and($html)->toMatch('/<span class="ep-h4"\s*>Nouveau<\/span>/');
});

test('seuls les documents publiés et présents sont proposés au téléchargement', function () {
    $service = Service::firstWhere('slug', 'bsc');
    Storage::disk('public')->put('documents/guide.pdf', 'contenu');
    $create = fn (array $data) => Document::factory()->for($service)->create($data);
    $ready = $create(['title_fr' => 'Guide prêt / 2026', 'path' => 'documents/guide.pdf']);
    $hidden = $create(['title_fr' => 'Guide masqué', 'path' => 'documents/guide.pdf', 'is_published' => false]);
    $lost = $create(['title_fr' => 'Guide perdu', 'path' => 'documents/absent.pdf']);
    $empty = $service->documents()->whereNull('path')->first();
    $url = fn (Document $document, string $slug = 'bsc') => FICHES."{$slug}/documents/{$document->uuid}";

    $html = $this->get(FICHES.'bsc')->assertSee('Guide prêt / 2026')->assertSee('href="http://localhost/documents/'.$ready->uuid.'"', false)
        ->assertDontSee('Guide masqué')->assertDontSee('Guide perdu')->assertDontSee('Procédure d’obtention')
        ->assertDontSee('Aucun document disponible')->getContent();
    expect(substr_count($html, 'sv-doc"'))->toBe(1)->and($html)->toContain('ep-chip--tint">PDF<');

    $this->get($url($ready))->assertOk()->assertDownload('guide-pret-2026.pdf');
    foreach ([$url($hidden), $url($lost), $url($empty), $url($ready, 'dut'), FICHES.'bsc/documents/1'] as $refused) {
        $this->get($refused)->assertNotFound();
    }
    $service->update(['is_published' => false]);
    $this->get($url($ready))->assertNotFound();
});

test('un document déposé depuis l’administration (disque privé) apparaît sur la fiche une fois publié', function () {
    Storage::fake('private');
    $service = Service::firstWhere('slug', 'dut');
    $published = Document::factory()->for($service)->stored()->create(['title_fr' => 'Guide du DUT déposé']);
    $draft = Document::factory()->for($service)->stored()->unpublished()->create(['title_fr' => 'Guide en préparation']);

    $this->get(FICHES.'dut')->assertOk()
        ->assertSee('Guide du DUT déposé')->assertSee('href="'.route('documents.download', $published).'"', false)
        ->assertDontSee('Guide en préparation')->assertDontSee(route('documents.download', $draft));

    $this->get(route('documents.download', $published))->assertOk()->assertDownload('guide-du-dut-depose.pdf');
    $this->get(FICHES."dut/documents/{$published->uuid}")->assertOk(); // ancienne adresse, lue sur le bon disque
    $this->get(FICHES."dut/documents/{$draft->uuid}")->assertNotFound();
});

test('le bouton dépend du visiteur', function () {
    $this->get(FICHES.'fret')->assertSee('Se connecter et continuer')->assertSee('Créer un compte chargeur');

    $this->actingAs(User::factory()->inOrganization()->create())->get('http://localhost/en/services/fret')
        ->assertSee('Open in my space')->assertSee('href="http://localhost/en/espace/fret"', false)
        ->assertDontSee('Log in and continue')->assertDontSee('/inscription"', false);

    $this->actingAs(confirmedAgent(StaffRole::Support))->get('http://localhost/en/services/fret')
        ->assertSee('Open the administration')->assertSee('href="http://localhost/admin"', false)->assertDontSee('/espace/', false);
});

test('après connexion, l’invité arrive sur l’écran du service', function (string $slug, string $space) {
    $user = User::factory()->inOrganization()->create();

    foreach (['', '/en'] as $prefix) {
        $target = strtok("http://localhost{$prefix}{$space}", '#');
        $this->get($target)->assertRedirect("http://localhost{$prefix}/connexion");
        $this->post("http://localhost{$prefix}/connexion", ['email' => $user->email, 'password' => 'password'])->assertRedirect($target);
        $this->post("http://localhost{$prefix}/deconnexion");
    }
})->with('services');

test('une adresse fournie par le visiteur est ignorée', function () {
    $user = User::factory()->inOrganization()->create();
    $query = '?retour=https://exemple.test&redirect=https://exemple.test&intended=https://exemple.test';

    preg_match('/href="([^"]*)" class="ep-pill ep-pill--dark sv-action"/', $this->get(FICHES.'dut'.$query)->getContent(), $link);
    expect($link[1])->toBe('http://localhost/espace/dut');
    $this->get($link[1]);
    $this->post('http://localhost/connexion'.$query, ['email' => $user->email, 'password' => 'password', 'url' => ['intended' => 'https://exemple.test']])
        ->assertRedirect('http://localhost/espace/dut');
});

test('un service en libre accès ne demande pas de compte', function () {
    $this->get(FICHES.'seminaires')->assertSee('Libre accès')->assertSee('Calendrier en libre accès')->assertDontSee('Compte chargeur requis');
});

test('la fiche fait peu de requêtes SQL, quel que soit le contenu', function () {
    $count = function () {
        DB::flushQueryLog();
        $this->get(FICHES.'bsc')->assertOk();

        return count(DB::getQueryLog());
    };
    DB::enableQueryLog();
    $first = $count(); // fiche, étapes, pièces, questions, documents, catalogue, paramètres

    $service = Service::firstWhere('slug', 'bsc');
    Faq::factory()->count(10)->for($service)->create();
    Document::factory()->count(10)->for($service)->create();
    Service::factory()->count(10)->create();

    expect($first)->toBeLessThanOrEqual(7)->and($count())->toBeLessThanOrEqual($first);
});

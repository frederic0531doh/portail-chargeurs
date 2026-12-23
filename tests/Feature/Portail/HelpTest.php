<?php

use App\Enums\StaffRole;
use App\Models\Faq;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const AIDE = 'http://localhost/aide';
const HELP = 'http://localhost/en/aide';

beforeEach(function () {
    $this->withoutVite();
    $this->seed(CatalogSeeder::class);
});

test('la page présente les coordonnées, les questions, le compte et les fiches', function () {
    $html = $this->get(AIDE)->assertOk()->assertSee('<title>Aide — Portail des Chargeurs</title>', false)
        ->assertSee('<meta name="description" content="Aide du Portail des Chargeurs', false)
        ->assertSeeInOrder([
            'Besoin d’aide sur le portail ?', 'Contacter l’OIC', 'href="tel:+2252721259933"', 'href="mailto:info@oic.ci"',
            'Treichville, rue Le Havre, Zone portuaire', '01 BP 3709 Abidjan 01', 'Horaires d’ouverture', '[à fournir]',
            'Questions fréquentes', 'BSC en ligne — Bordereau de Suivi de Cargaison', 'href="http://localhost/services/bsc"', 'Puis-je faire ma demande sans compte ?',
            'Votre compte', 'href="http://localhost/connexion"', 'href="http://localhost/inscription"', 'href="http://localhost/mot-de-passe-oublie"',
            'id="ticket"', '02 — Écrire à l’assistance', 'Envoyer ma question',
            'id="fiches"', '03 — Fiches des services', 'Plateformes en ligne', 'Services de terrain', 'Accompagnement',
        ], false)->assertDontSee('Quel est le coût du BSC ?')->assertDontSee('préciser par l’OIC')->assertDontSee('jusqu’à sa résolution')->assertDontSee('provisoire')->assertDontSee('portail.help')->getContent();

    expect(substr_count($html, '<h1'))->toBe(1)->and(substr_count($html, '<form'))->toBe(2); // langue, ticket
    $sheets = substr($html, strpos($html, 'id="fiches"'), strpos($html, '<footer') - strpos($html, 'id="fiches"'));
    expect(preg_match_all('~href="http://localhost/services/[a-z-]+"~', $sheets))->toBe(12);
});

test('en anglais, l’interface est traduite et les contenus sans traduction gardent lang="fr"', function () {
    $faqs = Service::firstWhere('slug', 'bsc')->faqs;
    $faqs[0]->update(['question_en' => 'Can I apply without an account?', 'answer_en' => 'No.']);

    $html = $this->get(HELP)->assertOk()->assertSee('<title>Help — Shippers’ Portal</title>', false)
        ->assertSee('<meta name="description" content="Help for the Shippers’ Portal', false)
        ->assertSee('Need help with the portal?')->assertSee('Opening hours')->assertSee('Forgot your password?')
        ->assertSee('<h3 lang="fr" class="ep-h3">BSC en ligne', false)->assertSee('<span lang="fr">'.e($faqs[1]->question_fr).'</span>', false)
        ->assertSee('href="http://localhost/en/services/bsc"', false)->assertDontSee('portail.help')->getContent();

    expect($html)->toMatch('/<span\s*>Can I apply without an account\?<\/span>/')->not->toContain('Puis-je faire ma demande sans compte');
});

test('seules les questions publiées, générales ou d’une fiche publiée, sont affichées', function () {
    $faq = fn (string $question, ?string $slug = null, array $data = []) => Faq::factory()
        ->create(['question_fr' => $question, 'service_id' => $slug ? Service::firstWhere('slug', $slug)->id : null, ...$data]);
    $faq('Question de l’escorte ?', 'escorte');
    $faq('Question du DUT ?', 'dut');
    $faq('Question générale seconde ?', null, ['position' => 2]);
    $faq('Question générale première ?', null, ['position' => 1]);
    $faq('Question brouillon ?', null, ['is_published' => false]);
    $faq('Brouillon du DUT ?', 'dut', ['is_published' => false]);
    $faq('Question supprimée ?')->delete();
    $faq('Question du transit ?', 'transit');
    $faq('Question des parcs ?', 'parcs');
    $faq('[Question à fournir]');
    Service::firstWhere('slug', 'transit')->update(['is_published' => false]);
    Service::firstWhere('slug', 'parcs')->delete();

    foreach ([AIDE, HELP] as $url) {
        $html = $this->get($url)->assertOk()
            ->assertSeeInOrder(['Question générale première ?', 'Question générale seconde ?', 'Puis-je faire ma demande sans compte ?', 'Question du DUT ?', 'Question de l’escorte ?'])
            ->assertDontSee('Question brouillon')->assertDontSee('Brouillon du DUT')->assertDontSee('Question supprimée')->assertDontSee('Question du transit')->assertDontSee('Question des parcs')
            ->assertDontSee('[Question à fournir]')->getContent();

        preg_match_all('/ id="([^"]+)"/', $html, $ids);
        expect($ids[1])->toBe(array_unique($ids[1]))
            ->and(substr_count($html, 'aria-expanded="true"'))->toBe(1);
    }
});

test('sans question ni fiche, un message clair est affiché', function () {
    Faq::query()->delete();
    $this->get(AIDE)->assertOk()->assertSee('Aucune question publiée pour le moment')->assertDontSee('ep-acc-btn', false);

    Service::query()->update(['is_published' => false]);
    $this->get(AIDE)->assertOk()->assertSee('Aucun service publié pour le moment');
    $this->get(HELP)->assertOk()->assertSee('No question published yet')->assertSee('No service published yet');
});

test('inscriptions fermées : aucun lien d’inscription dans la page, la connexion reste', function () {
    $main = function () {
        $html = $this->get(AIDE)->assertOk()->getContent();

        return substr($html, strpos($html, '<main'), strpos($html, '</main>') - strpos($html, '<main'));
    };
    expect($main())->toContain('/inscription"')->not->toContain('Les inscriptions ne sont pas encore ouvertes.');

    $this->app->detectEnvironment(fn () => 'production');
    expect($main())->not->toContain('/inscription"')->toContain('Les inscriptions ne sont pas encore ouvertes.')
        ->toContain('/connexion"')->toContain('/mot-de-passe-oublie"');
});

test('un utilisateur connecté est dirigé vers son espace', function () {
    $this->actingAs(User::factory()->inOrganization()->create())->get(HELP)->assertOk()
        ->assertSee('You are logged in.')->assertSee('href="http://localhost/en/espace"', false)
        ->assertDontSee('/connexion"', false)->assertDontSee('/inscription"', false)->assertDontSee('/mot-de-passe-oublie"', false);

    $this->actingAs(confirmedAgent(StaffRole::Support))->get(HELP)->assertOk()
        ->assertSee('href="http://localhost/admin"', false)->assertDontSee('/en/espace"', false);
});

test('une coordonnée absente ou attendue est marquée, sans lien vide', function () {
    Setting::put('contact', ['address' => '[à fournir]', 'postal_box' => null, 'phone' => '[à fournir]', 'email' => null]);

    $html = $this->get(AIDE)->assertOk()->assertDontSee('href="tel:', false)->assertDontSee('href="mailto:', false)->getContent();
    $card = substr($html, strpos($html, 'id="contact"'), strpos($html, '</dl>') - strpos($html, 'id="contact"'));
    expect(substr_count($card, '[à fournir]'))->toBe(4);
});

test('tous les accès à l’aide mènent à la page', function (string $prefix, string $label) {
    $help = 'http://localhost'.$prefix.'/aide';
    // Page Aide, ou son formulaire de ticket (#ticket, ?service=).
    $count = fn (string $path) => preg_match_all('~href="'.preg_quote($help, '~').'["#?]~', $this->get('http://localhost'.$prefix.$path)->getContent());

    expect($count('/'))->toBe(4) // en-tête, liste des invités, section #aide (« Créer un ticket »), pied de page
        ->and($count('/services/bsc'))->toBe(3)
        ->and($count('/aide'))->toBe(2)
        ->and($count('/inconnu'))->toBe(1);
    $this->get('http://localhost'.$prefix.'/')->assertSee('id="aide"', false)->assertSee($label)->assertDontSee('/#aide"', false);
})->with([['', 'Créer un ticket'], ['/en', 'Create a ticket']]);

test('l’accueil, l’inscription et l’aide annoncent la même règle d’ouverture', function (string $locale, string $rule) {
    $prefix = 'http://localhost'.($locale === 'en' ? '/en' : '');
    foreach (['/inscription', '/aide', '/'] as $page) {
        $response = $this->get($prefix.$page)->assertOk()->assertSee($rule);
    }
    $response->assertDontSee('Après validation par l’OIC')->assertDontSee('Once approved by the OIC');
    expect(__('portail.home.steps', locale: $locale)[2]['text'])->toBe(__('portail.auth.register_text', locale: $locale));
})->with([
    ['fr', 'Votre espace s’ouvre dès que votre e-mail est vérifié. L’OIC vérifie ensuite votre structure, avant l’envoi de votre première demande.'],
    ['en', 'Your space opens as soon as your e-mail is verified. The OIC then verifies your organisation, before you submit your first request.'],
]);

test('la page fait peu de requêtes SQL, quel que soit le contenu', function () {
    $count = function () {
        DB::flushQueryLog();
        $this->get(AIDE)->assertOk();

        return count(DB::getQueryLog());
    };
    DB::enableQueryLog();
    $first = $count(); // catalogue, questions, paramètres

    Service::factory()->count(5)->has(Faq::factory()->count(3))->create();
    Faq::factory()->count(10)->create();

    expect($first)->toBeLessThanOrEqual(3)->and($count())->toBeLessThanOrEqual($first);
});

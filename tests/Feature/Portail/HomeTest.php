<?php

use App\Actions\Account\RegisterShipper;
use App\Enums\NoticeKind;
use App\Enums\ServiceCategory;
use App\Enums\StaffRole;
use App\Models\Document;
use App\Models\Notice;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed(CatalogSeeder::class);
});

/** @return list<string> titres des cartes, dans l'ordre de la page */
function homeCards(TestResponse $response): array
{
    preg_match_all('/data-category="[a-z]+".*?<span class="ep-h4"[^>]*>(.*?)<\/span>/s', $response->getContent(), $matches);

    return array_map(fn ($title) => html_entity_decode($title, ENT_QUOTES), $matches[1]);
}

test('les 12 services viennent de la base, dans l’ordre', function () {
    Service::where('slug', 'bsc')->update(['title_fr' => 'Titre modifié en base', 'position' => 99]);

    $response = $this->get('http://localhost/')->assertOk()->assertDontSee('Écran provisoire');

    expect(homeCards($response))->toHaveCount(12)
        ->toBe(Service::published()->pluck('title_fr')->all())
        ->and(homeCards($response)[11])->toBe('Titre modifié en base');
});

test('les compteurs des filtres sont exacts', function () {
    $this->get('http://localhost/')->assertSeeInOrder(['Tous · 12', 'En ligne · 5', 'Terrain · 4', 'Accompagnement · 3']);

    Service::where('slug', 'bsc')->update(['is_published' => false]);
    Service::factory()->create(['category' => ServiceCategory::Field, 'position' => 13]);

    $this->get('http://localhost/')->assertSeeInOrder(['Tous · 12', 'En ligne · 4', 'Terrain · 5', 'Accompagnement · 3']);
});

test('un service non publié est absent de la grille, du bandeau et des raccourcis', function () {
    Service::where('slug', 'geolocalisation')->update(['is_published' => false]);

    $response = $this->get('http://localhost/')->assertSee('Obtenir un BSC')->assertDontSee('Suivre un convoi');

    expect(homeCards($response))->toHaveCount(11)->not->toContain('Géolocalisation des convois')
        ->and($response->getContent())->not->toMatch('/class="tk-item">Géolocalisation</')->not->toContain('/services/geolocalisation');
});

test('le bandeau défilant lit chaque service une seule fois', function () {
    $html = $this->get('http://localhost/')->getContent();

    expect(substr_count($html, 'class="tk-item"'))->toBe(24)
        ->and(preg_match_all('/class="tk-set"\s+aria-hidden="true"/', $html))->toBe(1)
        ->and($html)->toContain('role="group" aria-label="Services du portail" tabindex="0"');
});

test('seuls les avis publiés et en cours sont affichés, le plus récent d’abord', function () {
    $this->travelTo('2026-12-19 12:00:00');
    Notice::factory()->create(['title_fr' => 'Avis ancien', 'starts_at' => '2026-12-01 08:00:00']);
    Notice::factory()->create(['title_fr' => 'Avis récent', 'starts_at' => '2026-12-16 08:00:00', 'kind' => NoticeKind::Maintenance, 'body_fr' => 'Texte détaillé']);
    Notice::factory()->create(['title_fr' => 'Avis périmé', 'ends_at' => '2026-12-18 08:00:00']);
    Notice::factory()->create(['title_fr' => 'Avis futur', 'starts_at' => '2026-12-25 08:00:00']);
    Notice::factory()->create(['title_fr' => 'Avis non publié', 'is_published' => false]);

    $this->get('http://localhost/')
        ->assertSeeInOrder(['st--wait', 'Maintenance', 'Avis récent', '16 déc. 2026', 'Texte détaillé', 'Avis ancien', '1 déc. 2026'])
        ->assertDontSee('Avis périmé')->assertDontSee('Avis futur')->assertDontSee('Avis non publié');
});

test('les avis suivent la date affichée : début de validité, sinon première publication', function () {
    $this->travelTo('2026-12-19 12:00:00');
    Notice::factory()->create(['title_fr' => 'Avis publié hier', 'published_at' => '2026-12-18 09:00:00', 'created_at' => '2026-11-01 09:00:00']);
    Notice::factory()->create(['title_fr' => 'Avis du 10', 'starts_at' => '2026-12-10 08:00:00', 'published_at' => '2026-12-17 08:00:00']);
    Notice::factory()->create(['title_fr' => 'Avis créé tôt', 'created_at' => '2026-12-05 08:00:00']);

    $this->get('http://localhost/')
        ->assertSeeInOrder(['Avis publié hier', '18 déc. 2026', 'Avis du 10', '10 déc. 2026', 'Avis créé tôt', '5 déc. 2026']);
});

test('en anglais, les contenus non traduits restent en français avec lang="fr"', function () {
    Service::where('slug', 'dut')->update(['title_en' => 'DUT online — translated', 'summary_en' => 'Translated summary']);
    Notice::factory()->create(['title_fr' => 'Avis sans traduction']);

    $this->get('http://localhost/en')->assertOk()
        ->assertSee('in a single portal.')->assertSee('As a guest, you can')->assertSee('All · 12')
        ->assertSeeInOrder(['lang="fr"', 'Bourse de Fret électronique'], false)
        ->assertSee('<span class="ep-h4" style="font-size: 20px; line-height: 26px;">DUT online — translated</span>', false)
        ->assertSee('<span lang="fr" class="ep-sm" style="color: #1F2A37;">Avis sans traduction</span>', false)
        ->assertSee('href="http://localhost/en/services/dut"', false);

    expect($this->get('http://localhost/')->getContent())->not->toContain('lang="fr">Avis');
});

test('un catalogue vide affiche un message, sans filtre ni bandeau', function () {
    Service::query()->update(['is_published' => false]);

    $this->get('http://localhost/')->assertOk()->assertSee('Aucun service publié pour le moment')->assertSee('Aucun avis en cours.')
        ->assertDontSee('role="tablist"', false)->assertDontSee('class="tk"', false)->assertDontSee('class="hq"', false);
});

test('la recherche filtre les services sans tenir compte des accents', function () {
    $cards = fn (string $query) => homeCards($this->get('http://localhost/?q='.urlencode($query))->assertOk());

    expect($cards('GEOLOCALISATION convois'))->toBe(['Géolocalisation des convois'])
        ->and($cards('entrepôt'))->toContain('Entrepôt réel sous douane')
        ->and($cards('guide de l\'utilisateur'))->toBe(['BSC en ligne — Bordereau de Suivi de Cargaison'])
        ->and($cards('   '))->toHaveCount(12);

    $this->get('http://localhost/?q=escorte')->assertSee('1 service correspond à « escorte »')->assertSee('Tous · 1')->assertSee('value="escorte"', false);
    $this->get('http://localhost/?q='.urlencode('<script>x'))->assertSee('Aucun service ne correspond')->assertDontSee('<script>x', false);
    $this->get('http://localhost/?q[]=bsc')->assertOk()->assertSee('Tous · 12');
});

test('la recherche ignore les documents non publiés', function () {
    Document::factory()->for(Service::firstWhere('slug', 'transit'))->create(['title_fr' => 'Zzyx interne', 'is_published' => false]);

    expect(homeCards($this->get('http://localhost/?q=zzyx')))->toBe([]);
});

test('tous les liens internes et les ancres répondent', function (string $home) {
    $html = $this->get($home)->getContent();
    preg_match_all('/<a [^>]*href="([^"]*)"/', $html, $matches);
    $links = collect($matches[1])->unique();

    expect($links)->not->toContain('#')->not->toContain('');

    $links->filter(fn (string $href) => str_starts_with($href, 'http://localhost'))->each(function (string $href) use ($html, $home) {
        [$url, $anchor] = array_pad(explode('#', $href, 2), 2, null);
        $response = $this->get($url);
        // Ancre de l'accueil, ou d'une autre page (« Créer un ticket » : /aide#ticket).
        $anchor ? expect(rtrim($url, '/') === rtrim($home, '/') ? $html : $response->getContent())->toContain('id="'.$anchor.'"', $href) : null;

        $status = $response->status();
        expect($status)->toBe(str_ends_with($url, '/espace') ? 302 : 200, $href);
    });

    $links->reject(fn (string $href) => str_starts_with($href, 'http://localhost') || $href === '#contenu')
        ->each(fn (string $href) => expect($href)->toBeIn(['https://oic.ci', 'tel:+2252721259933', 'mailto:info@oic.ci']));
})->with(['http://localhost/', 'http://localhost/en']);

test('l’aide montre les coordonnées des paramètres et aucun formulaire de ticket', function () {
    Setting::put('contact', ['phone' => '+225 01 02 03', 'email' => null]);

    $response = $this->get('http://localhost/')->assertSee('href="tel:+225010203"', false)->assertSee('[à fournir]')->assertDontSee('info@oic.ci');

    expect(substr_count($response->getContent(), '<form'))->toBe(2); // recherche et langue
});

test('l’accueil n’annonce que ce que l’inscription demande, et aucun suivi promis', function () {
    $this->get('http://localhost/')
        ->assertSee('Numéro de compte contribuable (NCC), numéro de registre du commerce (RCCM) et nom du représentant.')
        ->assertSee('Pour toute question sur le portail ou sur une démarche, contactez l’OIC.')
        ->assertDontSee('pièce du représentant')->assertDontSee('Liste à confirmer')->assertDontSee('jusqu’à sa résolution');
    $this->get('http://localhost/en')
        ->assertSee('Taxpayer account number (NCC), trade register number (RCCM) and the representative’s name.')
        ->assertSee('For any question about the portal or a procedure, please contact the OIC.')
        ->assertDontSee('identity document')->assertDontSee('List to be confirmed')->assertDontSee('until it is resolved');

    expect(RegisterShipper::rules())->toHaveKeys(['legal_name', 'profile', 'ncc', 'rccm', 'name', 'phone', 'email']);
});

test('un utilisateur connecté voit « Mon espace »', function () {
    $this->get('http://localhost/')->assertSee('Mode invité')->assertSee('Se connecter')->assertDontSee('Mon espace');

    $this->actingAs(User::factory()->inOrganization()->create(['name' => 'Aminata Koné']))->get('http://localhost/')
        ->assertSee('Mon espace')->assertSee('Bonjour, Aminata Koné')->assertSee('href="http://localhost/espace"', false)
        ->assertDontSee('Se connecter')->assertDontSee('Créer mon compte');

    $this->actingAs(User::factory()->staff(StaffRole::SuperAdmin)->create())->get('http://localhost/en')
        ->assertSee('href="http://localhost/admin"', false)->assertDontSee('/espace"', false);
});

test('la page demande peu de requêtes SQL, quel que soit le nombre de services', function () {
    $count = function (string $url) {
        DB::flushQueryLog();
        $this->get($url)->assertOk();

        return count(DB::getQueryLog());
    };
    DB::enableQueryLog();
    Notice::factory()->count(3)->create();

    $first = $count('http://localhost/'); // services, avis, paramètres
    Service::factory()->count(10)->create();

    expect($first)->toBeLessThanOrEqual(3)
        ->and($count('http://localhost/'))->toBeLessThanOrEqual($first)
        ->and($count('http://localhost/?q=bsc'))->toBeLessThanOrEqual($first + 1);
});

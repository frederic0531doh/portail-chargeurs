<?php

use App\Models\BscRequest;
use App\Models\Convoy;
use App\Models\DutDocument;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

uses(RefreshDatabase::class);

const BSC = '00000000-0000-4000-8000-000000004812';
const DUT = '00000000-0000-4000-8000-000000011873';
const CONVOY = '00000000-0000-4000-8000-000000000412';

beforeEach(function () {
    $this->withoutVite();
    $this->seed(CatalogSeeder::class);
    $this->shipper = User::factory()->inOrganization()->create(['name' => 'Aminata Koné']);
    BscRequest::factory()->for($this->shipper->currentOrganization())->create(['uuid' => BSC]);
    DutDocument::factory()->for($this->shipper->currentOrganization())->create(['uuid' => DUT]);
    Convoy::factory()->for($this->shipper->currentOrganization())->create(['uuid' => CONVOY]);
});

dataset('pages publiques', [
    '/', '/aide', '/connexion', '/inscription', '/mot-de-passe-oublie',
    '/services/bsc', '/services/dut', '/services/fret', '/services/geolocalisation', '/services/parcs', '/services/entrepot-sous-douane',
    '/services/transit', '/services/escorte', '/services/carte-chargeur', '/services/sysanev', '/services/seminaires', '/services/observatoire',
]);

dataset('pages de l’espace', [
    '/espace', '/espace/bsc', '/espace/bsc/nouveau', '/espace/bsc/'.BSC, '/espace/bsc/'.BSC.'/etape/1', '/espace/bsc/'.BSC.'/etape/5',
    '/espace/dut', '/espace/dut/nouveau', '/espace/dut/'.DUT, '/espace/dut/'.DUT.'/modification', '/espace/dut/'.DUT.'/verification',
    '/espace/convois', '/espace/convois/'.CONVOY, '/espace/convois/nouveau', '/espace/convois/vehicules',
    '/espace/fret', '/espace/fret?onglet=camions', '/espace/fret?onglet=publications',
    '/espace/terrain', '/espace/terrain/parcs', '/espace/terrain/entrepot', '/espace/terrain/transit', '/espace/terrain/escorte',
    '/espace/carte', '/espace/notifications', '/espace/profil', '/espace/structure', '/espace/assistance',
]);

test('une page publique répond à un invité, en français et en anglais', function (string $url) {
    $this->get($url)->assertOk()->assertSee('<html lang="fr">', false)->assertSee('Portail des Chargeurs');
    $this->get('http://localhost/en'.$url)->assertOk()->assertSee('<html lang="en">', false)->assertSee('Shippers’ Portal');
})->with('pages publiques');

test('l’espace redirige un invité vers la connexion', function (string $url) {
    $this->get($url)->assertRedirect(route('login'));
})->with('pages de l’espace');

test('l’espace répond à un utilisateur connecté, en français et en anglais', function (string $url) {
    $this->actingAs($this->shipper);

    $this->get($url)->assertOk()->assertSee('Aminata Koné')->assertSee('aria-label="Espace chargeur"', false);
    $this->get('http://localhost/en'.$url)->assertOk()->assertSee('aria-label="Shipper space"', false);
})->with('pages de l’espace');

test('un identifiant inconnu donne une page introuvable', function (string $url) {
    $this->actingAs($this->shipper)->get($url)->assertNotFound();
})->with([
    '/services/inconnu', '/verifier/dut/inconnu', '/verifier/carte/inconnu', '/langue/de',
    '/espace/bsc/99999999-9999-4999-8999-999999999999', '/espace/bsc/4812', '/espace/bsc/'.DUT, '/espace/bsc/'.BSC.'/etape/6',
    '/espace/dut/'.BSC, '/espace/convois/'.BSC, '/espace/terrain/autre', '/espace/fret?onglet=autre', '/espace/fret?onglet[]=offres',
    'http://localhost/en/services/inconnu',
]);

test('l’ancien jeton d’aperçu de la carte n’ouvre plus rien, quel que soit l’environnement', function () {
    $this->get('/verifier/carte/apercu')->assertNotFound()->assertSee('Carte inconnue');

    $this->app->detectEnvironment(fn () => 'production');
    $this->get('/verifier/carte/apercu')->assertNotFound();
});

test('les listes sans page propre redirigent vers leur section', function () {
    $this->get('http://localhost/services')->assertRedirect('http://localhost/#services');
    $this->actingAs($this->shipper)->get('http://localhost/espace/seminaires')->assertRedirect('http://localhost/espace/carte#seminaires');
});

test('un utilisateur connecté ne revoit pas la connexion', function () {
    $this->actingAs($this->shipper)->get('/connexion')->assertRedirect(route('app.dashboard'));
});

test('la page de vérification de l’e-mail demande une connexion', function () {
    $this->get('/verification-email')->assertRedirect(route('login'));
    $this->actingAs(User::factory()->unverified()->inOrganization()->create())->get('/verification-email')->assertOk();
});

test('la bascule FR | EN garde la page et ses paramètres', function () {
    $back = urlencode('/espace/fret?onglet=camions');

    $this->get('http://localhost/langue/en?retour='.$back)->assertHeader('Location', 'http://localhost/en/espace/fret?onglet=camions');
    $this->get('http://localhost/en/langue/fr?retour='.$back)->assertHeader('Location', 'http://localhost/espace/fret?onglet=camions');
});

test('la bascule de langue refuse une adresse extérieure', function (string $back) {
    $location = $this->get('http://localhost/langue/fr?retour='.urlencode($back))->assertRedirect()->headers->get('Location');

    expect(rtrim($location, '/'))->toBe('http://localhost');
})->with(['https://exemple.test', '//exemple.test', '/\\exemple.test', "/\t/exemple.test", 'exemple.test']);

test('en anglais, les liens gardent le préfixe et les images restent à la racine', function () {
    $this->get('http://localhost/en/services/bsc?x=1')
        ->assertSee('href="http://localhost/en/connexion"', false)
        ->assertSee('src="http://localhost/images/portail/logo-oic-blanc.png"', false)
        ->assertSee('value="/services/bsc?x=1"', false);
});

test('en anglais, l’invité est renvoyé vers la connexion en anglais', function () {
    $this->get('http://localhost/en/espace')->assertHeader('Location', 'http://localhost/en/connexion');
});

test('l’API et l’administration n’ont pas de version anglaise', function (string $url) {
    $this->get($url)->assertNotFound();
})->with(['http://localhost/en/api/v1/me', 'http://localhost/en/admin']);

test('la recherche globale filtre les dossiers et échappe la saisie', function () {
    $this->actingAs($this->shipper);
    $organization = $this->shipper->currentOrganization();
    DutDocument::factory()->for($organization)->create()->forceFill(['reference' => 'DUT-2026-11873'])->save();
    BscRequest::factory()->for($organization)->create()->forceFill(['reference' => 'BSC-2026-04790'])->save();

    $this->get('/espace')->assertSee('DUT-2026-11873')->assertSee('BSC-2026-04790');
    $this->get('/espace?q=dut-2026')->assertSee('DUT-2026-11873')->assertDontSee('BSC-2026-04790');
    $this->get('/espace?q='.urlencode('<script>x'))->assertSee('Aucun dossier ne correspond')->assertDontSee('<script>x', false);
});

test('la démonstration des composants n’existe qu’en local', function () {
    $this->get('/_portail/composants')->assertNotFound();

    $this->app->detectEnvironment(fn () => 'production');
    $this->get('/_portail/composants')->assertNotFound();

    $this->app->detectEnvironment(fn () => 'local');
    $this->get('/_portail/composants')->assertOk()->assertSee('Composants du portail')->assertSee('Bourse de Fret électronique');
});

enum PortailBadgeStatus: string
{
    case Validated = 'validated';

    public function label(): string
    {
        return 'Validé';
    }

    public function color(): string
    {
        return 'ok';
    }
}

test('status-badge accepte un enum du domaine et neutralise une couleur inconnue', function () {
    expect(Blade::render('<x-portail.status-badge :status="$s" />', ['s' => PortailBadgeStatus::Validated]))
        ->toContain('st st--ok')->toContain('Validé')
        ->and(Blade::render('<x-portail.status-badge label="X" color="badge-error" />'))->toContain('st st--draft');
});

test('field relie l’erreur au champ et ne réaffiche pas un mot de passe', function () {
    view()->share('errors', (new ViewErrorBag)->put('default', new MessageBag(['email' => 'Adresse invalide.'])));

    $html = Blade::render('<x-portail.field name="email" label="E-mail" help="Aide" required /><x-portail.field name="pw" type="password" value="secret" label="Mot de passe" />');

    expect($html)->toContain('aria-invalid="true"')->toContain('aria-describedby="f-email-aide f-email-erreur"')
        ->toContain('Adresse invalide.')->not->toContain('secret');
});

test('les fichiers de langue français et anglais ont les mêmes clés', function () {
    $keys = fn (string $locale) => array_keys(Arr::dot(require lang_path($locale.'/portail.php')));

    expect($keys('en'))->toBe($keys('fr'));
});

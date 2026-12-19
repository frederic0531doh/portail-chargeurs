<?php

use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    // Laravel n'exige pas de jeton CSRF pendant les tests : l'expiration est provoquée.
    $expired = fn () => throw new TokenMismatchException('CSRF token mismatch.');
    Route::middleware('web')->match(['get', 'post'], '/_test/expire', $expired);
    Route::middleware('web')->get('/_test/refus', fn () => abort(403, 'Détail interne SQLSTATE'));
    Route::middleware('web')->post('/admin/_test/expire', $expired);
    Route::post('/api/v1/_test/expire', $expired);
});

dataset('langues des erreurs', ['fr' => ['', 'fr'], 'en' => ['/en', 'en']]);

test('404 : page du portail, traduite, avec un chemin utile', function (string $prefix, string $locale) {
    $this->get("http://localhost{$prefix}/inconnu")->assertNotFound()
        ->assertSee('<html lang="'.$locale.'">', false)
        ->assertSee(__('portail.errors.404.title', locale: $locale))->assertSee(__('portail.errors.404.text', locale: $locale))
        ->assertSee('href="http://localhost'.$prefix.'/connexion"', false)->assertSee('href="http://localhost'.$prefix.'/#services"', false)
        ->assertSee('value="/inconnu"', false)
        ->assertDontSee(__('portail.errors.previous', locale: $locale))->assertDontSee('NotFoundHttpException')->assertDontSee('The route');
})->with('langues des erreurs');

test('la page précédente n’est proposée que sur ce site, et jamais vers la page en erreur', function () {
    $link = fn (string $referer) => $this->get('http://localhost/inconnu', ['Referer' => $referer])->assertNotFound();

    $link('http://localhost/services/bsc')->assertSee('Page précédente')->assertSee('href="http://localhost/services/bsc"', false);
    foreach (['https://exemple.test/piege', 'http://localhost.exemple.test/', 'javascript:alert(1)', 'http://localhost/inconnu'] as $referer) {
        $link($referer)->assertDontSee('Page précédente')->assertDontSee('exemple.test')->assertDontSee('javascript:alert');
    }
});

test('419 : le formulaire a expiré, la page invite à recommencer', function (string $prefix, string $locale) {
    $this->post("http://localhost{$prefix}/_test/expire", [], ['Referer' => "http://localhost{$prefix}/connexion"])->assertStatus(419)
        ->assertSee(__('portail.errors.419.title', locale: $locale))->assertSee(__('portail.errors.419.text', locale: $locale))
        ->assertSeeInOrder(['href="http://localhost'.$prefix.'/connexion"', __('portail.errors.retry', locale: $locale)], false)
        ->assertDontSee('class="lgs', false)->assertDontSee('CSRF');

    $this->flushHeaders()->post("http://localhost{$prefix}/_test/expire")->assertStatus(419)
        ->assertDontSee(__('portail.errors.retry', locale: $locale))->assertSee(__('portail.nav.home', locale: $locale));
})->with('langues des erreurs');

test('403 : aucun détail technique, mais le motif métier est donné', function (string $prefix, string $locale) {
    $this->get("http://localhost{$prefix}/_test/refus")->assertForbidden()
        ->assertSee(__('portail.errors.403.title', locale: $locale))->assertSee(__('portail.errors.403.text', locale: $locale))->assertDontSee('SQLSTATE');

    $this->actingAs(confirmedAgent(StaffRole::Support))->get("http://localhost{$prefix}/espace")->assertForbidden()
        ->assertSee(__('domain.shipper_only', locale: $locale));
})->with('langues des erreurs');

test('403 : un compte sans structure n’est pas renvoyé en boucle vers son espace', function () {
    $this->actingAs(User::factory()->create())->get('http://localhost/espace')->assertForbidden()
        ->assertSee('Contactez l’OIC.')->assertSee('href="http://localhost/#aide"', false)->assertDontSee('/connexion"', false);
});

test('un visiteur connecté retrouve son espace', function () {
    $this->seed(CatalogSeeder::class);
    $user = User::factory()->inOrganization()->create();
    $this->post('http://localhost/connexion', ['email' => $user->email, 'password' => 'password']);

    $this->get('http://localhost/services/inconnu')->assertNotFound()->assertSee('Mon espace')->assertDontSee('Se connecter');
});

test('les pages s’affichent sans base de données ni session', function (string $path) {
    $default = config('database.default');
    config([
        'database.connections.absente' => ['driver' => 'sqlite', 'database' => base_path('absent/base.sqlite')],
        'database.default' => 'absente', 'session.driver' => 'database', 'cache.default' => 'database',
    ]);

    try {
        $response = $this->get('http://localhost'.$path);
    } finally {
        config(['database.default' => $default]);
    }

    $response->assertNotFound()->assertSee('class="ac er"', false);
})->with(['/inconnu', '/en/inconnu']);

test('une page d’erreur ne fait aucune requête SQL', function () {
    DB::enableQueryLog();
    foreach (['/inconnu', '/_test/refus', '/_test/expire'] as $path) {
        $this->get('http://localhost'.$path);
    }

    expect(DB::getQueryLog())->toBe([]);
});

test('l’administration garde les pages d’origine de Laravel', function () {
    $this->actingAs(confirmedAgent(StaffRole::SuperAdmin))->get('/admin/inconnu')->assertNotFound()->assertSee('Not Found')->assertDontSee('class="ac', false);
    $this->post('/admin/_test/expire')->assertStatus(419)->assertSee('Page Expired')->assertDontSee('class="ac', false);
    $this->actingAs(User::factory()->inOrganization()->create())->get('/admin')->assertForbidden()->assertDontSee('class="ac', false);
});

test('l’API garde ses erreurs JSON', function () {
    $this->get('/api/v1/inconnu')->assertNotFound()->assertHeader('Content-Type', 'application/json')->assertJsonPath('code', 'not_found');
    $this->get('/api/v1/services/inconnu')->assertNotFound()->assertJsonPath('code', 'not_found');
    $this->post('/api/v1/_test/expire')->assertStatus(419)->assertHeader('Content-Type', 'application/json');
    $this->getJson('http://localhost/inconnu')->assertNotFound()->assertHeader('Content-Type', 'application/json');
});

<?php

use App\Enums\StaffRole;
use App\Models\Document;
use App\Models\Faq;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

// Le client de test envoie « en-us » par défaut.
beforeEach(fn () => $this->withHeader('Accept-Language', 'fr'));

test('/config donne les coordonnées, les liens et laisse null ce qui n’est pas fourni', function () {
    $this->getJson('/api/v1/config')->assertOk()
        ->assertJsonPath('data.links.website', 'https://oic.ci')
        ->assertJsonPath('data.links.privacy', null)
        ->assertJsonPath('data.contact.email', 'info@oic.ci')
        ->assertJsonPath('data.mobile.min_version', null)
        ->assertJsonPath('data.maintenance.enabled', false);

    Setting::put('links', ['guce' => 'https://exemple.test']);
    $this->getJson('/api/v1/config')->assertJsonPath('data.links.guce', 'https://exemple.test')->assertJsonPath('data.links.website', 'https://oic.ci');
});

test('/services liste les 12 services et filtre par catégorie', function () {
    $this->seed(CatalogSeeder::class);

    $this->getJson('/api/v1/services')->assertOk()->assertJsonCount(12, 'data')
        ->assertJsonPath('data.0.slug', 'bsc')->assertJsonPath('data.0.icon', 'bsc')->assertJsonMissingPath('data.0.id');
    $this->getJson('/api/v1/services?filter[category]=field')->assertOk()->assertJsonCount(4, 'data');
    $this->getJson('/api/v1/services?filter[category]=autre')->assertUnprocessable()->assertJsonValidationErrors('filter.category');
    $this->getJson('/api/v1/services?filter=field')->assertUnprocessable();
});

test('la fiche d’un service ne montre que le contenu publié', function () {
    $service = Service::factory()->create(['slug' => 'test']);
    Faq::factory()->for($service)->create(['question_fr' => 'Publiée ?']);
    Faq::factory()->for($service)->create(['is_published' => false]);
    Document::factory()->for($service)->create(['is_published' => false]);
    Service::factory()->create(['slug' => 'masque', 'is_published' => false]);

    $this->getJson('/api/v1/services/test')->assertOk()->assertJsonCount(1, 'data.faqs')->assertJsonCount(0, 'data.documents')
        ->assertJsonPath('data.faqs.0.question', 'Publiée ?');
    $this->getJson('/api/v1/services/masque')->assertNotFound();
    $this->getJson('/api/v1/services/inconnu')->assertNotFound()->assertExactJson(['message' => 'Ressource introuvable.', 'code' => 'not_found']);
});

test('Accept-Language choisit la langue, avec repli sur le français', function () {
    Service::factory()->create(['slug' => 'a', 'title_fr' => 'Titre', 'title_en' => 'Title']);
    Service::factory()->create(['slug' => 'b', 'title_fr' => 'Sans traduction']);

    $this->getJson('/api/v1/services/a', ['Accept-Language' => ''])->assertJsonPath('data.title', 'Titre')->assertHeader('Content-Language', 'fr');
    $this->getJson('/api/v1/services/a', ['Accept-Language' => 'en-GB,en;q=0.9'])->assertJsonPath('data.title', 'Title')->assertJsonPath('data.category_label', 'Online platform');
    $this->getJson('/api/v1/services/b', ['Accept-Language' => 'en'])->assertJsonPath('data.title', 'Sans traduction');
    $this->getJson('/api/v1/services/a', ['Accept-Language' => 'de'])->assertJsonPath('data.title', 'Titre');
    $this->getJson('/api/v1/inconnu', ['Accept-Language' => 'en'])->assertNotFound()->assertJsonPath('message', 'Resource not found.');
});

test('une version trop ancienne reçoit 426 et l’adresse de mise à jour', function () {
    Setting::put('mobile_min_version', '1.10.0');
    Setting::put('mobile_update_urls', ['android' => 'https://exemple.test/app']);

    $this->getJson('/api/v1/services', ['X-App-Version' => '1.9.0', 'X-App-Platform' => 'android'])->assertStatus(426)
        ->assertJsonPath('code', 'app.update_required')->assertJsonPath('update_url', 'https://exemple.test/app');
    $this->getJson('/api/v1/services', ['X-App-Version' => '1.10.0'])->assertOk();
    $this->getJson('/api/v1/services')->assertOk();
    $this->getJson('/api/v1/config', ['X-App-Version' => '1.0.0'])->assertOk()->assertJsonPath('data.mobile.min_version', '1.10.0');
});

test('la maintenance donne 503 partout sauf /config', function () {
    Setting::put('maintenance', ['enabled' => true, 'message_fr' => 'Retour à midi', 'retry_after' => 120]);

    $this->getJson('/api/v1/services')->assertServiceUnavailable()->assertHeader('Retry-After', 120)
        ->assertExactJson(['message' => 'Retour à midi', 'code' => 'maintenance', 'retry_after' => 120]);
    $this->postJson('/api/v1/auth/login')->assertServiceUnavailable();
    $this->getJson('/api/v1/config')->assertOk()->assertJsonPath('data.maintenance.message', 'Retour à midi');
});

test('la limite générale est de 120 requêtes par minute', function () {
    foreach (range(1, 120) as $i) {
        $this->getJson('/api/v1/services')->assertOk();
    }
    $this->getJson('/api/v1/services')->assertTooManyRequests();
});

test('une erreur interne ne révèle rien hors débogage, et toute erreur est en JSON', function () {
    config(['app.debug' => false]);
    Route::get('/api/v1/_erreur', fn () => throw new RuntimeException('secret interne'));

    $this->get('/api/v1/_erreur')->assertInternalServerError()->assertExactJson(['message' => 'Une erreur est survenue. Réessayez plus tard.', 'code' => 'server_error']);
    $this->get('/api/v1/me')->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
    $this->deleteJson('/api/v1/services')->assertMethodNotAllowed()->assertJsonPath('code', 'method_not_allowed');
});

test('la documentation de l’API est réservée au super administrateur', function () {
    $this->get('/docs/api')->assertForbidden();
    $this->actingAs(User::factory()->inOrganization()->create())->get('/docs/api')->assertForbidden();
    $this->actingAs(User::factory()->staff(StaffRole::Support)->create())->get('/docs/api.json')->assertForbidden();

    $admin = User::factory()->staff(StaffRole::SuperAdmin)->create();
    $this->actingAs($admin)->get('/docs/api')->assertForbidden(); // double authentification non confirmée
    $this->actingAs($admin)->get('/docs/api.json')->assertForbidden();

    $admin->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($admin)->get('/docs/api')->assertOk();
    $this->actingAs($admin)->get('/docs/api.json')->assertOk()
        ->assertJsonPath('paths./auth/login.post.tags.0', 'Auth');
});

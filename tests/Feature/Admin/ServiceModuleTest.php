<?php

use App\Enums\ServiceCategory;
use App\Enums\StaffRole;
use App\Models\Document;
use App\Models\Faq;
use App\Models\Organization;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

/** @return list<string> codes des fiches de la liste, dans l'ordre de la page */
function serviceList(string $query = ''): array
{
    preg_match_all('/<span class="block text-sm font-normal text-base-content\/70">(\w+) ·/', test()->get('/admin/services'.$query)->assertOk()->getContent(), $matches);

    return $matches[1];
}

test('un éditeur ou un super administrateur ouvre les fiches services', function (StaffRole $role) {
    $service = Service::factory()->create(['code' => 'BSC', 'slug' => 'bsc']);
    $this->actingAs(confirmedAgent($role));

    $this->get(route('admin.services.index'))->assertOk()->assertSee('Fiches services')->assertSee($service->title_fr);
    $this->get(route('admin.services.show', $service))->assertOk()->assertSee($service->title_fr);
    $this->get('/admin')->assertSeeHtml('href="'.route('admin.services.index').'"');
})->with(['editor' => [StaffRole::Editor], 'super_admin' => [StaffRole::SuperAdmin]]);

test('les autres agents et les chargeurs reçoivent un refus', function (?StaffRole $role) {
    $service = Service::factory()->create();
    $this->actingAs($role ? confirmedAgent($role) : User::factory()->inOrganization(Organization::factory()->verified()->create())->create());

    $this->get(route('admin.services.index'))->assertForbidden();
    $this->get(route('admin.services.show', $service))->assertForbidden();
})->with([...collect(StaffRole::cases())->reject(fn ($role) => in_array($role, [StaffRole::SuperAdmin, StaffRole::Editor], true))->mapWithKeys(fn ($role) => [$role->value => [$role]])->all(), 'chargeur' => [null]]);

test('un invité est envoyé vers la connexion des agents', function () {
    $service = Service::factory()->create();

    $this->get(route('admin.services.index'))->assertRedirect(route('admin.login'));
    $this->get(route('admin.services.show', $service))->assertRedirect(route('admin.login'));
});

test('la liste suit l’ordre du portail et se filtre par catégorie et publication', function () {
    Service::factory()->create(['code' => 'DEUX', 'position' => 2, 'category' => ServiceCategory::Field]);
    Service::factory()->create(['code' => 'UN', 'position' => 1]);
    Service::factory()->create(['code' => 'TROIS', 'position' => 3, 'category' => ServiceCategory::Field, 'is_published' => false]);
    Service::factory()->create(['code' => 'SUPPRIME', 'position' => 4])->delete();
    $this->actingAs(confirmedAgent(StaffRole::Editor));

    expect(serviceList())->toBe(['UN', 'DEUX', 'TROIS'])
        ->and(serviceList('?categorie=field'))->toBe(['DEUX', 'TROIS'])
        ->and(serviceList('?publication=masquee'))->toBe(['TROIS'])
        ->and(serviceList('?categorie=field&publication=publiee'))->toBe(['DEUX'])
        ->and(serviceList('?categorie=inconnue&publication[]=x'))->toHaveCount(3);
    $this->get('/admin/services?categorie=support')->assertSee('Aucune fiche ne correspond à ces critères.');
});

test('la fiche montre les textes FR et EN, les étapes, les pièces, les questions et les documents', function () {
    $service = Service::factory()->create([
        'slug' => 'bsc', 'code' => 'BSC', 'title_fr' => 'BSC en ligne', 'title_en' => 'Online BSC',
        'body_fr' => '[Présentation détaillée à fournir par l’OIC]', 'fee_note' => '[à fournir]',
    ]);
    $service->steps()->create(['position' => 1, 'title_fr' => 'Créer un compte', 'title_en' => 'Create an account', 'requires_account' => true]);
    $service->requirements()->create(['label_fr' => 'Connaissement', 'is_mandatory' => true, 'document_kind' => 'bill_of_lading']);
    Faq::factory()->for($service)->create(['question_fr' => 'Quel délai ?', 'answer_fr' => '[à fournir]']);
    Document::factory()->for($service)->create(['title_fr' => 'Guide du BSC', 'path' => null]);
    $this->actingAs(confirmedAgent(StaffRole::Editor));

    $this->get(route('admin.services.show', $service))->assertOk()
        ->assertSee('Online BSC')
        ->assertSee('Create an account')
        ->assertSee('Connaissement (Bill of Lading)')
        ->assertSee('Incomplète : non affichée')
        ->assertSee('Guide du BSC')
        ->assertSee('Fichier à fournir')
        ->assertSee('À fournir')
        ->assertDontSee('Consultation seulement')
        ->assertSeeHtml('href="'.route('services.show', $service).'"');
});

test('une fiche supprimée est introuvable', function () {
    $service = Service::factory()->create();
    $service->delete();
    $this->actingAs(confirmedAgent(StaffRole::Editor));

    $this->get(route('admin.services.show', $service))->assertNotFound();
});

<?php

use App\Enums\StaffRole;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\Faq;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->service = Service::factory()->create(['slug' => 'bsc', 'code' => 'BSC', 'title_fr' => 'BSC en ligne', 'position' => 1, 'is_published' => false]);
});

/** Journal écrit par l'agent pour cette action. */
function serviceLogged(string $action, User $by): bool
{
    return ActivityLog::query()->where('action', $action)->where('user_id', $by->id)->exists();
}

test('les écrans de modification s’ouvrent pour un éditeur et la fiche propose les actions', function () {
    $faq = Faq::factory()->for($this->service)->create(['question_fr' => 'Quel délai ?', 'answer_fr' => '[à fournir]', 'is_published' => false]);
    Document::factory()->create(['title_fr' => 'Guide sans fiche', 'service_id' => null]);
    $this->actingAs(confirmedAgent(StaffRole::Editor));

    $this->get(route('admin.services.show', $this->service))->assertOk()
        ->assertSee('Modifier les textes')->assertSee('Publier la fiche')->assertSee('Guide sans fiche')
        ->assertSee('Publication impossible : question ou réponse française à compléter.')
        ->assertSeeHtml('href="'.route('admin.services.faqs.edit', [$this->service, $faq]).'"');
    $this->get(route('admin.services.index'))->assertOk()->assertSee('Modifier l’ordre d’affichage');

    foreach ([route('admin.services.edit', $this->service), route('admin.services.steps.edit', $this->service), route('admin.services.requirements.edit', $this->service),
        route('admin.services.faqs.create', $this->service), route('admin.services.faqs.edit', [$this->service, $faq])] as $url) {
        $this->get($url)->assertOk();
    }
});

test('un éditeur enregistre les textes de la fiche, puis rien ne change au second envoi', function () {
    $editor = confirmedAgent(StaffRole::Editor);
    $data = ['title_fr' => 'BSC en ligne', 'title_en' => 'Online BSC', 'summary_fr' => '  Résumé fourni.  ', 'fee_note' => '', 'icon' => 'bsc', 'requires_account' => '1', 'code' => 'AUTRE'];

    $this->actingAs($editor)->put(route('admin.services.update', $this->service), $data)
        ->assertRedirect(route('admin.services.show', $this->service))->assertSessionHas('success');

    expect($this->service->fresh())->title_en->toBe('Online BSC')->summary_fr->toBe('Résumé fourni.')->fee_note->toBeNull()->code->toBe('BSC')
        ->and(serviceLogged('service.updated', $editor))->toBeTrue();

    $this->put(route('admin.services.update', $this->service), $data)->assertSessionHas('info', 'Aucune modification.');
});

test('une erreur de saisie de la fiche revient au formulaire avec son message', function () {
    $this->actingAs(confirmedAgent(StaffRole::Editor))->from(route('admin.services.edit', $this->service))
        ->put(route('admin.services.update', $this->service), ['title_fr' => '', 'icon' => 'inconnue'])
        ->assertRedirect(route('admin.services.edit', $this->service))
        ->assertSessionHasErrors(['title_fr' => 'Le champ titre (français) est obligatoire.', 'icon']);

    expect($this->service->fresh()->title_fr)->toBe('BSC en ligne');
});

test('un éditeur réordonne les fiches en envoyant la liste complète', function () {
    $second = Service::factory()->create(['position' => 2]);
    $editor = confirmedAgent(StaffRole::Editor);

    $this->actingAs($editor)->put(route('admin.services.reorder'), ['uuids' => [$second->uuid, $this->service->uuid]])
        ->assertRedirect(route('admin.services.index'))->assertSessionHas('success');

    expect($second->fresh()->position)->toBe(1)->and($this->service->fresh()->position)->toBe(2)
        ->and(serviceLogged('services.reordered', $editor))->toBeTrue();

    $this->from(route('admin.services.index'))->put(route('admin.services.reorder'), ['uuids' => [$second->uuid]])
        ->assertRedirect(route('admin.services.index'))->assertSessionHasErrors('uuids');
});

test('un éditeur publie puis masque la fiche', function () {
    $editor = confirmedAgent(StaffRole::Editor);

    $this->actingAs($editor)->post(route('admin.services.publish', $this->service))
        ->assertRedirect(route('admin.services.show', $this->service))->assertSessionHas('success');
    expect($this->service->fresh()->is_published)->toBeTrue()->and(serviceLogged('service.published', $editor))->toBeTrue();

    $this->post(route('admin.services.publish', $this->service))->assertSessionHas('info', 'Aucune modification.');

    $this->post(route('admin.services.unpublish', $this->service))->assertSessionHas('success');
    expect($this->service->fresh()->is_published)->toBeFalse()->and(serviceLogged('service.unpublished', $editor))->toBeTrue();
});

test('un éditeur ajoute, modifie, retire et ordonne les étapes', function () {
    $first = $this->service->steps()->create(['position' => 1, 'title_fr' => 'Créer un compte']);
    $removed = $this->service->steps()->create(['position' => 2, 'title_fr' => 'Étape retirée']);
    $editor = confirmedAgent(StaffRole::Editor);

    $this->actingAs($editor)->put(route('admin.services.steps.update', $this->service), ['steps' => [
        ['uuid' => '', 'title_fr' => 'Nouvelle étape', 'title_en' => '', 'text_fr' => '', 'text_en' => '', 'requires_account' => '0'],
        ['uuid' => $first->uuid, 'title_fr' => 'Créer un compte', 'title_en' => 'Create an account', 'text_fr' => '', 'text_en' => '', 'requires_account' => '1'],
    ]])->assertRedirect(route('admin.services.show', $this->service).'#etapes')->assertSessionHas('success');

    expect($this->service->steps()->get()->map->only(['title_fr', 'position'])->all())->toBe([
        ['title_fr' => 'Nouvelle étape', 'position' => 1], ['title_fr' => 'Créer un compte', 'position' => 2],
    ])->and($first->fresh()->title_en)->toBe('Create an account')
        ->and($removed->fresh())->toBeNull()
        ->and(serviceLogged('service.steps_updated', $editor))->toBeTrue();
});

test('une étape sans titre français revient au formulaire avec l’erreur de sa ligne', function () {
    $this->actingAs(confirmedAgent(StaffRole::Editor))->from(route('admin.services.steps.edit', $this->service))
        ->put(route('admin.services.steps.update', $this->service), ['steps' => [['uuid' => '', 'title_fr' => 'Première'], ['uuid' => '', 'title_fr' => '']]])
        ->assertRedirect(route('admin.services.steps.edit', $this->service))
        ->assertSessionHasErrors(['steps.1.title_fr' => 'Le champ titre (français) est obligatoire.']);

    expect($this->service->steps()->count())->toBe(0);
});

test('un éditeur modifie les pièces et le libellé d’une pièce contrôlée', function () {
    $locked = $this->service->requirements()->create(['label_fr' => 'Connaissement', 'is_mandatory' => true, 'document_kind' => 'bill_of_lading']);
    $free = $this->service->requirements()->create(['label_fr' => 'Pièce libre', 'is_mandatory' => true]);
    $editor = confirmedAgent(StaffRole::Editor);

    $this->actingAs($editor)->get(route('admin.services.requirements.edit', $this->service))->assertOk()->assertSee('Connaissement (Bill of Lading)');

    $this->put(route('admin.services.requirements.update', $this->service), ['requirements' => [
        ['uuid' => $locked->uuid, 'label_fr' => 'Connaissement original', 'label_en' => 'Bill of lading'],
        ['uuid' => '', 'label_fr' => 'Nouvelle pièce', 'label_en' => '', 'is_mandatory' => '0'],
    ]])->assertRedirect(route('admin.services.show', $this->service).'#pieces')->assertSessionHas('success');

    expect($locked->fresh())->label_fr->toBe('Connaissement original')->document_kind->toBe('bill_of_lading')->is_mandatory->toBeTrue()
        ->and($free->fresh())->toBeNull()
        ->and($this->service->requirements()->where('label_fr', 'Nouvelle pièce')->value('is_mandatory'))->toBeFalsy()
        ->and(serviceLogged('service.requirements_updated', $editor))->toBeTrue();
});

test('retirer une pièce contrôlée à la soumission est refusé avec un message', function () {
    $locked = $this->service->requirements()->create(['label_fr' => 'Connaissement', 'is_mandatory' => true, 'document_kind' => 'bill_of_lading']);

    $this->actingAs(confirmedAgent(StaffRole::Editor))
        ->put(route('admin.services.requirements.update', $this->service), ['requirements' => [['uuid' => '', 'label_fr' => 'Autre pièce']]])
        ->assertRedirect(route('admin.services.requirements.edit', $this->service))
        ->assertSessionHas('error', __('domain.service_requirement_locked', ['label' => 'Connaissement']))
        ->assertSessionHasInput('requirements');

    expect($locked->fresh())->not->toBeNull()->and($this->service->requirements()->count())->toBe(1);
});

test('un éditeur ajoute, modifie, ordonne et retire les questions de la fiche', function () {
    $existing = Faq::factory()->for($this->service)->create(['position' => 1]);
    $editor = confirmedAgent(StaffRole::Editor);

    $this->actingAs($editor)->post(route('admin.services.faqs.store', $this->service), ['question_fr' => 'Quel délai ?', 'answer_fr' => 'Réponse fournie.'])
        ->assertRedirect(route('admin.services.show', $this->service).'#questions')->assertSessionHas('success');
    $created = $this->service->faqs()->where('question_fr', 'Quel délai ?')->sole();
    expect($created)->is_published->toBeFalse()->position->toBe(2)->and(serviceLogged('faq.saved', $editor))->toBeTrue();

    $this->put(route('admin.services.faqs.update', [$this->service, $created]), ['question_fr' => 'Quel délai ?', 'answer_fr' => 'Réponse fournie.'])
        ->assertSessionHas('info', 'Aucune modification.');
    $this->put(route('admin.services.faqs.update', [$this->service, $created]), ['question_fr' => 'Quel délai ?', 'answer_fr' => 'Autre réponse.', 'question_en' => 'How long?'])
        ->assertSessionHas('success');
    expect($created->fresh())->answer_fr->toBe('Autre réponse.')->question_en->toBe('How long?');

    $this->put(route('admin.services.faqs.reorder', $this->service), ['uuids' => [$created->uuid, $existing->uuid]])->assertSessionHas('success');
    expect($created->fresh()->position)->toBe(1)->and(serviceLogged('faqs.reordered', $editor))->toBeTrue();

    $this->delete(route('admin.services.faqs.destroy', [$this->service, $created]))->assertSessionHas('success');
    expect($created->fresh()->trashed())->toBeTrue()->and($existing->fresh()->position)->toBe(1)
        ->and(serviceLogged('faq.deleted', $editor))->toBeTrue();
});

test('une question sans réponse française revient au formulaire', function () {
    $this->actingAs(confirmedAgent(StaffRole::Editor))->from(route('admin.services.faqs.create', $this->service))
        ->post(route('admin.services.faqs.store', $this->service), ['question_fr' => 'Quel délai ?', 'answer_fr' => ''])
        ->assertRedirect(route('admin.services.faqs.create', $this->service))
        ->assertSessionHasErrors(['answer_fr' => 'Le champ réponse (français) est obligatoire.']);

    expect($this->service->faqs()->count())->toBe(0);
});

test('un éditeur publie et masque une question complète', function () {
    $faq = Faq::factory()->for($this->service)->create(['is_published' => false]);
    $editor = confirmedAgent(StaffRole::Editor);

    $this->actingAs($editor)->post(route('admin.services.faqs.publish', [$this->service, $faq]))->assertSessionHas('success');
    expect($faq->fresh()->is_published)->toBeTrue()->and(serviceLogged('faq.published', $editor))->toBeTrue();

    $this->post(route('admin.services.faqs.unpublish', [$this->service, $faq]))->assertSessionHas('success');
    expect($faq->fresh()->is_published)->toBeFalse()->and(serviceLogged('faq.unpublished', $editor))->toBeTrue();
});

test('publier une question incomplète en français est refusé avec un message', function () {
    $faq = Faq::factory()->for($this->service)->create(['answer_fr' => '[à fournir]', 'is_published' => false]);

    $this->actingAs(confirmedAgent(StaffRole::Editor))->post(route('admin.services.faqs.publish', [$this->service, $faq]))
        ->assertRedirect(route('admin.services.show', $this->service).'#questions')
        ->assertSessionHas('error', __('domain.faq_not_answered'));

    expect($faq->fresh()->is_published)->toBeFalse();
});

test('une question d’une autre fiche est introuvable depuis cette fiche', function () {
    $faq = Faq::factory()->for(Service::factory())->create();

    $this->actingAs(confirmedAgent(StaffRole::Editor))->delete(route('admin.services.faqs.destroy', [$this->service, $faq]))->assertNotFound();
    expect($faq->fresh()->trashed())->toBeFalse();
});

test('un éditeur lie un document sans fiche puis le détache', function () {
    $document = Document::factory()->create(['service_id' => null, 'title_fr' => 'Guide du BSC']);
    $editor = confirmedAgent(StaffRole::Editor);

    $this->actingAs($editor)->post(route('admin.services.documents.link', $this->service), ['document' => $document->uuid])
        ->assertRedirect(route('admin.services.show', $this->service).'#documents')->assertSessionHas('success');
    expect($document->fresh()->service_id)->toBe($this->service->id)->and(serviceLogged('service.document_linked', $editor))->toBeTrue();

    $this->delete(route('admin.services.documents.unlink', [$this->service, $document]))->assertSessionHas('success');
    expect($document->fresh()->service_id)->toBeNull()->and(serviceLogged('service.document_unlinked', $editor))->toBeTrue();
});

test('lier un document d’une autre fiche est refusé avec un message', function () {
    $document = Document::factory()->for(Service::factory())->create();

    $this->actingAs(confirmedAgent(StaffRole::Editor))->post(route('admin.services.documents.link', $this->service), ['document' => $document->uuid])
        ->assertSessionHas('error', __('domain.service_document_elsewhere'));

    expect($document->fresh()->service_id)->not->toBe($this->service->id);
});

/**
 * Toutes les écritures du module, sur une fiche, une question et un document liés.
 *
 * @return array<string, array{0: string, 1: string}> nom => [méthode, adresse]
 */
function serviceWriteRoutes(Service $service, Faq $faq, Document $document): array
{
    return [
        'update' => ['put', route('admin.services.update', $service)],
        'reorder' => ['put', route('admin.services.reorder')],
        'publish' => ['post', route('admin.services.publish', $service)],
        'unpublish' => ['post', route('admin.services.unpublish', $service)],
        'steps' => ['put', route('admin.services.steps.update', $service)],
        'requirements' => ['put', route('admin.services.requirements.update', $service)],
        'faq store' => ['post', route('admin.services.faqs.store', $service)],
        'faq update' => ['put', route('admin.services.faqs.update', [$service, $faq])],
        'faq destroy' => ['delete', route('admin.services.faqs.destroy', [$service, $faq])],
        'faq reorder' => ['put', route('admin.services.faqs.reorder', $service)],
        'faq publish' => ['post', route('admin.services.faqs.publish', [$service, $faq])],
        'faq unpublish' => ['post', route('admin.services.faqs.unpublish', [$service, $faq])],
        'document link' => ['post', route('admin.services.documents.link', $service)],
        'document unlink' => ['delete', route('admin.services.documents.unlink', [$service, $document])],
    ];
}

test('un agent BSC reçoit un refus sur chaque écriture et un invité va à la connexion', function () {
    $faq = Faq::factory()->for($this->service)->create();
    $document = Document::factory()->for($this->service)->create();
    $routes = serviceWriteRoutes($this->service, $faq, $document);

    foreach ($routes as $name => [$method, $url]) {
        $this->{$method}($url, ['title_fr' => 'Pirate'])->assertRedirect(route('admin.login'));
    }

    $this->actingAs(confirmedAgent(StaffRole::BscOfficer));

    foreach ($routes as $name => [$method, $url]) {
        expect($this->{$method}($url, ['title_fr' => 'Pirate'])->status())->toBe(403, "Écriture « {$name} »");
    }

    $this->get(route('admin.services.edit', $this->service))->assertForbidden();
    expect($this->service->fresh()->title_fr)->toBe('BSC en ligne')->and(ActivityLog::query()->where('action', 'like', '%service%')->orWhere('action', 'like', 'faq%')->exists())->toBeFalse();
});

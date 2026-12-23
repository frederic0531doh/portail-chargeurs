<?php

use App\Enums\DocumentKind;
use App\Enums\StaffRole;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\Service;
use App\Models\User;
use App\Support\Admin\UploadLimit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('private');
    Storage::fake('public');
    $this->editor = confirmedAgent(StaffRole::Editor);
});

/** Journal écrit par l'agent pour ce document. */
function adminDocumentLogged(string $action, Document $document, User $by): bool
{
    return ActivityLog::query()->where('action', $action)->where('user_id', $by->id)->whereMorphedTo('subject', $document)->exists();
}

function adminDocumentPdf(string $name = 'Guide du chargeur.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%%EOF");
}

/** @return array<string, mixed> */
function adminDocumentForm(array $overrides = []): array
{
    return [...['title_fr' => 'Guide saisi', 'title_en' => '', 'kind' => 'guide', 'service' => ''], ...$overrides];
}

test('la liste filtre par publication, type et fiche, et le menu mène au module', function () {
    $service = Service::factory()->create(['code' => 'BSC', 'slug' => 'bsc']);
    Document::factory()->stored()->create(['title_fr' => 'Guide publié', 'service_id' => $service->id, 'title_en' => 'Guide', 'size' => 1536]);
    Document::factory()->unpublished()->create(['title_fr' => 'Formulaire en attente', 'kind' => DocumentKind::Form]);
    $this->actingAs($this->editor);

    $this->get(route('admin.documents.index'))->assertOk()
        ->assertSee('Guide publié')->assertSee('Formulaire en attente')->assertSee('1,5 Ko')->assertSee('PDF')
        ->assertSee('Fichier à fournir')->assertSee('À fournir')->assertSee('Traduit')
        ->assertSeeHtml('href="'.route('admin.documents.index').'"');
    $this->get(route('admin.documents.index', ['statut' => 'non-publies']))->assertSee('Formulaire en attente')->assertDontSee('Guide publié');
    $this->get(route('admin.documents.index', ['type' => 'form']))->assertSee('Formulaire en attente')->assertDontSee('Guide publié');
    $this->get(route('admin.documents.index', ['fiche' => 'bsc']))->assertSee('Guide publié')->assertDontSee('Formulaire en attente');
    $this->get(route('admin.documents.index', ['fiche' => 'sans-fiche']))->assertSee('Formulaire en attente')->assertDontSee('Guide publié');
    $this->get(route('admin.documents.index', ['q' => 'formulaire']))->assertSee('Formulaire en attente')->assertDontSee('Guide publié');
});

test('un éditeur dépose un document non publié, rattaché à une fiche', function () {
    $service = Service::factory()->create(['slug' => 'bsc']);
    $this->actingAs($this->editor);

    $this->get(route('admin.documents.create'))->assertOk()->assertSee('20 Mo au plus');

    $this->post(route('admin.documents.store'), [...adminDocumentForm(['service' => 'bsc']), 'file' => adminDocumentPdf()])
        ->assertSessionHas('success');

    $document = Document::query()->sole();
    expect($document)->is_published->toBeFalse()->service_id->toBe($service->id)->title_en->toBeNull()->mime_type->toBe('application/pdf')
        ->and($document->hasFile())->toBeTrue()
        ->and(adminDocumentLogged('document.created', $document, $this->editor))->toBeTrue();

    $this->get(route('admin.documents.show', $document))->assertOk()->assertSee('Guide du chargeur.pdf')->assertSee('Publier le document')
        ->assertSee('Document déposé');
});

test('le dépôt signale le titre manquant et un fichier refusé', function () {
    $this->actingAs($this->editor)->from(route('admin.documents.create'))
        ->post(route('admin.documents.store'), [...adminDocumentForm(['title_fr' => ' ']), 'file' => adminDocumentPdf()])
        ->assertRedirect(route('admin.documents.create'))->assertSessionHasErrors('title_fr');

    $this->post(route('admin.documents.store'), [...adminDocumentForm(), 'file' => UploadedFile::fake()->createWithContent('guide.pdf', 'MZ'.str_repeat("\0", 64))])
        ->assertSessionHasErrors(['file' => __('domain.document_file_type')]);

    $this->post(route('admin.documents.store'), adminDocumentForm())->assertSessionHasErrors(['file' => 'Choisissez le fichier à déposer.']);

    expect(Document::query()->count())->toBe(0);
});

test('un fichier refusé par PHP pour sa taille est expliqué dans le formulaire', function () {
    $file = new UploadedFile('', 'gros.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);

    $this->actingAs($this->editor)->from(route('admin.documents.create'))
        ->post(route('admin.documents.store'), [...adminDocumentForm(), 'file' => $file])
        ->assertRedirect(route('admin.documents.create'))
        ->assertSessionHasErrors(['file' => UploadLimit::uploadFailedMessage($file)]);

    expect(session('errors')->first('file'))->toContain('taille acceptée par le serveur');
});

test('un envoi plus gros que post_max_size rouvre le formulaire avec un message', function () {
    $max = UploadLimit::iniBytes('post_max_size');

    if ($max <= 0) {
        $this->markTestSkipped('post_max_size sans limite.');
    }

    $this->actingAs($this->editor);
    $response = $this->call('POST', route('admin.documents.store'), [], [], [], [
        'CONTENT_LENGTH' => $max + 1,
        'HTTP_REFERER' => route('admin.documents.create'),
    ]);

    $response->assertStatus(303)->assertRedirect(route('admin.documents.create', ['envoi' => 'trop-volumineux']));
    $this->get(route('admin.documents.create', ['envoi' => 'trop-volumineux']))->assertOk()
        ->assertSee('Envoi refusé par le serveur : le fichier est trop volumineux', false);
    expect(Document::query()->count())->toBe(0);
});

test('un éditeur modifie un document, et un envoi identique ne change rien', function () {
    $service = Service::factory()->create(['slug' => 'bsc']);
    $document = Document::factory()->stored()->unpublished()->create(['title_fr' => 'Guide', 'kind' => DocumentKind::Guide]);
    $this->actingAs($this->editor);

    $this->get(route('admin.documents.edit', $document))->assertOk();

    $this->put(route('admin.documents.update', $document), adminDocumentForm(['title_fr' => 'Guide']))
        ->assertSessionHas('info', 'Aucune modification.');
    expect(adminDocumentLogged('document.updated', $document, $this->editor))->toBeFalse();

    $this->put(route('admin.documents.update', $document), adminDocumentForm(['title_fr' => 'Guide', 'title_en' => 'Guide EN', 'kind' => 'form', 'service' => 'bsc']))
        ->assertRedirect(route('admin.documents.show', $document))->assertSessionHas('success');
    expect($document->fresh())->kind->toBe(DocumentKind::Form)->title_en->toBe('Guide EN')->service_id->toBe($service->id)
        ->and(adminDocumentLogged('document.updated', $document, $this->editor))->toBeTrue();

    $this->get(route('admin.documents.show', $document))->assertSee('Document modifié')->assertSee('Champs modifiés');
});

test('passer directement d’une fiche à une autre est refusé en message d’erreur', function () {
    $current = Service::factory()->create(['slug' => 'bsc']);
    Service::factory()->create(['slug' => 'dut']);
    $document = Document::factory()->stored()->create(['service_id' => $current->id]);

    $this->actingAs($this->editor)->put(route('admin.documents.update', $document), adminDocumentForm(['title_fr' => $document->title_fr, 'service' => 'dut']))
        ->assertRedirect(route('admin.documents.edit', $document))->assertSessionHas('error', __('domain.service_document_elsewhere'));

    expect($document->fresh()->service_id)->toBe($current->id);
});

test('un éditeur remplace le fichier, qui garde son adresse et sa publication', function () {
    $document = Document::factory()->stored()->create();
    $oldPath = $document->path;

    $this->actingAs($this->editor)->put(route('admin.documents.file', $document), ['file' => adminDocumentPdf('Nouvelle version.pdf')])
        ->assertRedirect(route('admin.documents.show', $document))->assertSessionHas('success');

    $fresh = $document->fresh();
    expect($fresh)->uuid->toBe($document->uuid)->is_published->toBeTrue()->original_name->toBe('Nouvelle version.pdf')
        ->and($fresh->path)->not->toBe($oldPath)
        ->and(Storage::disk('private')->exists($oldPath))->toBeFalse()
        ->and(adminDocumentLogged('document.file_replaced', $document, $this->editor))->toBeTrue();
});

test('un fichier refusé au remplacement laisse le document intact', function () {
    $document = Document::factory()->stored()->create();

    $this->actingAs($this->editor)->put(route('admin.documents.file', $document), ['file' => UploadedFile::fake()->image('photo.png')])
        ->assertSessionHasErrors('file');

    expect($document->fresh()->path)->toBe($document->path);
});

test('un éditeur publie, retire de la publication puis supprime un document', function () {
    $document = Document::factory()->stored()->unpublished()->create();
    $this->actingAs($this->editor);

    $this->post(route('admin.documents.publish', $document))->assertSessionHas('success');
    expect($document->fresh()->is_published)->toBeTrue()->and(adminDocumentLogged('document.published', $document, $this->editor))->toBeTrue();
    $this->get(route('admin.documents.show', $document))->assertSee($document->url());
    $this->post(route('admin.documents.publish', $document))->assertSessionHas('info', 'Aucune modification.');

    $this->post(route('admin.documents.unpublish', $document))->assertSessionHas('success');
    expect($document->fresh()->is_published)->toBeFalse()->and(adminDocumentLogged('document.unpublished', $document, $this->editor))->toBeTrue();

    $this->delete(route('admin.documents.destroy', $document))->assertRedirect(route('admin.documents.index'))->assertSessionHas('success');
    expect($document->fresh()->trashed())->toBeTrue()->and(adminDocumentLogged('document.deleted', $document, $this->editor))->toBeTrue()
        ->and(Storage::disk('private')->exists($document->path))->toBeTrue();
    $this->get(route('admin.documents.show', $document))->assertNotFound();
});

test('publier un document sans fichier est refusé, et le bouton est désactivé', function () {
    $document = Document::factory()->unpublished()->create();
    $this->actingAs($this->editor);

    $this->get(route('admin.documents.show', $document))->assertOk()->assertSee(__('domain.document_file_missing'))
        ->assertSee('aria-describedby="publication-indisponible"', false);

    $this->post(route('admin.documents.publish', $document))
        ->assertRedirect(route('admin.documents.show', $document))->assertSessionHas('error', __('domain.document_file_missing'));
    expect($document->fresh()->is_published)->toBeFalse();
});

test('l’agent télécharge un document non publié', function () {
    $document = Document::factory()->stored()->unpublished()->create(['title_fr' => 'Guide interne']);

    $this->actingAs($this->editor)->get(route('admin.documents.download', $document))
        ->assertOk()->assertDownload('guide-interne.pdf');
    $this->get(route('documents.download', $document))->assertNotFound();
});

test('la fiche service mène à la fiche du document lié', function () {
    $service = Service::factory()->create();
    $document = Document::factory()->stored()->create(['service_id' => $service->id]);

    $this->actingAs($this->editor)->get(route('admin.services.show', $service))->assertOk()
        ->assertSeeHtml('href="'.route('admin.documents.show', $document).'"')
        ->assertSeeHtml('href="'.route('admin.documents.download', $document).'"')
        ->assertDontSeeHtml('href="'.route('services.document', [$service, $document]).'"');
});

/**
 * Toutes les routes du module.
 *
 * @return array<string, array{0: string, 1: string}> nom => [méthode, adresse]
 */
function adminDocumentRoutes(Document $document): array
{
    return [
        'index' => ['get', route('admin.documents.index')],
        'create' => ['get', route('admin.documents.create')],
        'store' => ['post', route('admin.documents.store')],
        'show' => ['get', route('admin.documents.show', $document)],
        'download' => ['get', route('admin.documents.download', $document)],
        'edit' => ['get', route('admin.documents.edit', $document)],
        'update' => ['put', route('admin.documents.update', $document)],
        'file' => ['put', route('admin.documents.file', $document)],
        'publish' => ['post', route('admin.documents.publish', $document)],
        'unpublish' => ['post', route('admin.documents.unpublish', $document)],
        'destroy' => ['delete', route('admin.documents.destroy', $document)],
    ];
}

test('un agent BSC reçoit un refus sur chaque route et un invité va à la connexion', function () {
    $document = Document::factory()->stored()->unpublished()->create(['title_fr' => 'Titre']);
    $routes = adminDocumentRoutes($document);
    $data = fn () => [...adminDocumentForm(['title_fr' => 'Pirate']), 'file' => adminDocumentPdf()];

    foreach ($routes as [$method, $url]) {
        $this->{$method}($url, $data())->assertRedirect(route('admin.login'));
    }

    $this->actingAs(confirmedAgent(StaffRole::BscOfficer));

    foreach ($routes as $name => [$method, $url]) {
        expect($this->{$method}($url, $data())->status())->toBe(403, $name);
    }

    expect($document->fresh())->title_fr->toBe('Titre')->is_published->toBeFalse()->trashed()->toBeFalse()
        ->and(Document::query()->count())->toBe(1);
});

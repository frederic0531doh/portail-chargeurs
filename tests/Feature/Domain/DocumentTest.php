<?php

use App\Actions\Document\CreateDocument;
use App\Actions\Document\DeleteDocument;
use App\Actions\Document\PublishDocument;
use App\Actions\Document\ReplaceDocumentFile;
use App\Actions\Document\UnpublishDocument;
use App\Actions\Document\UpdateDocument;
use App\Enums\DocumentKind;
use App\Enums\StaffRole;
use App\Exceptions\ActionRefused;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\Service;
use App\Models\User;
use App\Rules\PublicDocumentFile;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');
    Storage::fake('public');
    $this->editor = User::factory()->staff(StaffRole::Editor)->create();
});

/** PDF minimal : le type est lu dans le contenu. */
function documentPdf(string $name = 'Guide du chargeur.pdf', int $padding = 0): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n".str_repeat('0', $padding)."\n%%EOF");
}

/**
 * Archive Office 2007+ minimale.
 *
 * @param  array<string, string>  $entries
 */
function documentOpenXml(string $name, array $entries): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'doc');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types/>');

    foreach ($entries as $entry => $content) {
        $zip->addFromString($entry, $content);
    }

    $zip->close();

    return new UploadedFile($path, $name, null, null, true);
}

/** Conteneur OLE2 (Word ou Excel 97-2003). */
function documentOle(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 1024));
}

/**
 * Champs en erreur de validation levée par `$run`.
 *
 * @return list<string>
 */
function documentErrors(Closure $run): array
{
    try {
        $run();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

/** @return array<string, mixed>|null modifications de la dernière entrée du journal pour cette action */
function documentLog(string $action): ?array
{
    return ActivityLog::query()->where('action', $action)->latest('id')->first()?->changes;
}

test('un document se dépose non publié, sur le disque privé, avec un nom d’origine assaini', function () {
    $service = Service::factory()->create(['slug' => 'bsc']);

    $document = app(CreateDocument::class)->handle($this->editor, [
        'title_fr' => 'Procédure BSC', 'title_en' => 'BSC procedure', 'kind' => 'procedure', 'service_id' => $service->id,
        'file' => documentPdf('../Procédure <BSC>.PDF'), 'is_published' => true,
    ]);

    expect($document->is_published)->toBeFalse()
        ->and($document->kind)->toBe(DocumentKind::Procedure)
        ->and($document->service_id)->toBe($service->id)
        ->and($document->disk)->toBe('private')
        ->and($document->mime_type)->toBe('application/pdf')
        ->and($document->original_name)->toBe('Procédure BSC.pdf')
        ->and($document->size)->toBeGreaterThan(0)
        ->and($document->path)->toStartWith('documents/')->toEndWith('.pdf');
    Storage::disk('private')->assertExists($document->path);
    Storage::disk('public')->assertMissing($document->path);

    expect(documentLog('document.created'))->toBe(['kind' => 'procedure', 'mime_type' => 'application/pdf', 'size' => $document->size, 'service' => 'bsc'])
        ->and(json_encode(ActivityLog::query()->get()->pluck('changes')))->not->toContain('Procédure')
        ->and(documentLog('service.document_linked'))->toBe(['document' => $document->uuid]);
});

test('Word et Excel sont acceptés d’après leur contenu', function (Closure $file, string $type) {
    $document = app(CreateDocument::class)->handle($this->editor, ['title_fr' => 'Formulaire', 'kind' => 'form', 'file' => $file()]);

    expect($document->mime_type)->toBe($type)
        ->and(pathinfo($document->path, PATHINFO_EXTENSION))->toBe(documentExtension($type));
})->with([
    'docx' => [fn () => documentOpenXml('formulaire.docx', ['word/document.xml' => '<w/>']), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
    'xlsx' => [fn () => documentOpenXml('tableau.xlsx', ['xl/workbook.xml' => '<x/>']), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
    'doc' => [fn () => documentOle('ancien.doc'), 'application/msword'],
    'xls' => [fn () => documentOle('ancien.xls'), 'application/vnd.ms-excel'],
]);

/** Extension d'enregistrement d'un type admis. */
function documentExtension(string $type): string
{
    return PublicDocumentFile::TYPES[$type][0];
}

test('un fichier dont le contenu n’est pas un document admis est refusé', function (Closure $file) {
    expect(documentErrors(fn () => app(CreateDocument::class)->handle($this->editor, ['title_fr' => 'Guide', 'kind' => 'guide', 'file' => $file()])))
        ->toBe(['file'])
        ->and(Document::query()->count())->toBe(0);
    expect(Storage::disk('private')->allFiles())->toBe([]);
})->with([
    'exécutable renommé en .pdf' => [fn () => UploadedFile::fake()->createWithContent('guide.pdf', "MZ\x90\x00".str_repeat("\0", 200))],
    'PDF renommé en .docx' => [fn () => documentPdf('guide.docx')],
    'Word renommé en .xlsx' => [fn () => documentOpenXml('guide.xlsx', ['word/document.xml' => '<w/>'])],
    'Word avec macros' => [fn () => documentOpenXml('guide.docx', ['word/document.xml' => '<w/>', 'word/vbaProject.bin' => 'macro'])],
    'archive ZIP quelconque' => [fn () => documentOpenXml('guide.docx', ['autre.txt' => 'texte'])],
    'conteneur OLE2 renommé en .pdf' => [fn () => documentOle('guide.pdf')],
    'image' => [fn () => UploadedFile::fake()->image('guide.png')],
]);

test('la taille maximale et les champs obligatoires sont contrôlés', function () {
    config(['portail.documents.max_kb' => 1]);

    expect(documentErrors(fn () => app(CreateDocument::class)->handle($this->editor, ['title_fr' => 'Guide', 'kind' => 'guide', 'file' => documentPdf(padding: 2048)])))
        ->toBe(['file'])
        ->and(documentErrors(fn () => app(CreateDocument::class)->handle($this->editor, ['title_fr' => '', 'kind' => 'autre', 'service_id' => 999999])))
        ->toEqualCanonicalizing(['title_fr', 'kind', 'service_id', 'file']);
    expect(Document::query()->count())->toBe(0);
});

test('la modification renvoie faux sans changement et journalise le type et la fiche', function () {
    $document = Document::factory()->stored()->create(['title_fr' => 'Guide', 'kind' => DocumentKind::Guide]);
    $service = Service::factory()->create(['slug' => 'dut']);

    expect(app(UpdateDocument::class)->handle($document, $this->editor, ['title_fr' => 'Guide', 'kind' => 'guide', 'path' => 'autre.pdf']))->toBeFalse()
        ->and(ActivityLog::query()->where('action', 'document.updated')->count())->toBe(0);

    expect(app(UpdateDocument::class)->handle($document, $this->editor, ['title_en' => 'Guide', 'kind' => 'form', 'service_id' => (string) $service->id]))->toBeTrue()
        ->and($document->fresh()->kind)->toBe(DocumentKind::Form)
        ->and(documentLog('document.updated'))->toBe([
            'fields' => ['service_id', 'title_en', 'kind'],
            'before' => ['kind' => 'guide', 'service' => null],
            'after' => ['kind' => 'form', 'service' => 'dut'],
        ])
        ->and(documentLog('service.document_linked'))->toBe(['document' => $document->uuid]);

    expect(app(UpdateDocument::class)->handle($document, $this->editor, ['service_id' => null]))->toBeTrue()
        ->and($document->fresh()->service_id)->toBeNull()
        ->and(documentLog('service.document_unlinked'))->toBe(['document' => $document->uuid])
        ->and(documentErrors(fn () => app(UpdateDocument::class)->handle($document, $this->editor, ['title_fr' => null])))->toBe(['title_fr']);
});

test('un document d’une autre fiche est à détacher avant d’être rattaché ailleurs', function () {
    $first = Service::factory()->create(['slug' => 'bsc']);
    $second = Service::factory()->create(['slug' => 'dut']);
    $document = Document::factory()->stored()->for($first)->create();

    expect(fn () => app(UpdateDocument::class)->handle($document, $this->editor, ['service_id' => $second->id]))
        ->toThrow(fn (ActionRefused $e) => expect($e->errorCode)->toBe('service.document_elsewhere'))
        ->and($document->fresh()->service_id)->toBe($first->id);
});

test('le remplacement garde l’uuid et la publication, et supprime l’ancien fichier', function () {
    $document = Document::factory()->stored()->create(['size' => 16]);
    $oldPath = $document->path;

    $replaced = app(ReplaceDocumentFile::class)->handle($document, $this->editor, documentOpenXml('nouveau.docx', ['word/document.xml' => '<w/>']));

    expect($replaced->uuid)->toBe($document->uuid)
        ->and($replaced->fresh()->is_published)->toBeTrue()
        ->and($replaced->path)->not->toBe($oldPath)->toEndWith('.docx')
        ->and($replaced->original_name)->toBe('nouveau.docx')
        ->and(documentLog('document.file_replaced'))->toBe([
            'before' => ['mime_type' => 'application/pdf', 'size' => 16],
            'after' => ['mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'size' => $replaced->size],
        ]);
    Storage::disk('private')->assertMissing($oldPath);
    Storage::disk('private')->assertExists($replaced->path);
});

test('un fichier refusé au remplacement laisse le document intact', function () {
    $document = Document::factory()->stored()->create();
    $path = $document->path;

    expect(documentErrors(fn () => app(ReplaceDocumentFile::class)->handle($document, $this->editor, UploadedFile::fake()->createWithContent('x.pdf', 'MZ'))))
        ->toBe(['file'])
        ->and($document->fresh()->path)->toBe($path);
    Storage::disk('private')->assertExists($path);
});

test('l’ancien fichier public partagé par un autre document n’est pas supprimé', function () {
    Storage::disk('public')->put('documents/commun.pdf', '%PDF-1.4');
    $document = Document::factory()->create(['path' => 'documents/commun.pdf']);
    Document::factory()->create(['path' => 'documents/commun.pdf']);

    app(ReplaceDocumentFile::class)->handle($document, $this->editor, documentPdf());

    expect($document->fresh()->disk)->toBe('private');
    Storage::disk('public')->assertExists('documents/commun.pdf');
});

test('la publication exige un fichier et ne change rien deux fois', function () {
    $document = Document::factory()->stored()->unpublished()->create();
    $empty = Document::factory()->unpublished()->create();

    expect(app(PublishDocument::class)->handle($document, $this->editor))->toBeTrue()
        ->and(app(PublishDocument::class)->handle($document, $this->editor))->toBeFalse()
        ->and(documentLog('document.published'))->toBe(['from' => 'unpublished', 'to' => 'published'])
        ->and(app(UnpublishDocument::class)->handle($document, $this->editor))->toBeTrue()
        ->and(app(UnpublishDocument::class)->handle($document, $this->editor))->toBeFalse()
        ->and($document->fresh()->is_published)->toBeFalse()
        ->and(documentLog('document.unpublished'))->toBe(['from' => 'published', 'to' => 'unpublished'])
        ->and(fn () => app(PublishDocument::class)->handle($empty, $this->editor))
        ->toThrow(fn (ActionRefused $e) => expect($e->errorCode)->toBe('document.file_missing'));
});

test('le retrait est doux et conserve le fichier', function () {
    $document = Document::factory()->stored()->create(['kind' => DocumentKind::Regulation]);

    app(DeleteDocument::class)->handle($document, $this->editor);

    expect(Document::query()->find($document->id))->toBeNull()
        ->and(Document::withTrashed()->find($document->id)->trashed())->toBeTrue()
        ->and(documentLog('document.deleted'))->toBe(['kind' => 'regulation', 'was_published' => true]);
    Storage::disk('private')->assertExists($document->path);
});

test('seuls l’éditeur et le super administrateur actifs gèrent les documents', function () {
    $document = Document::factory()->stored()->create();
    $allowed = User::factory()->staff(StaffRole::SuperAdmin)->create();

    foreach ([
        User::factory()->staff(StaffRole::BscOfficer)->create(),
        User::factory()->staff(StaffRole::Editor)->create(['is_active' => false]),
        User::factory()->create(),
    ] as $refused) {
        expect($refused->can('viewAny', Document::class))->toBeFalse()
            ->and(fn () => app(CreateDocument::class)->handle($refused, ['title_fr' => 'Guide', 'kind' => 'guide', 'file' => documentPdf()]))->toThrow(AuthorizationException::class)
            ->and(fn () => app(UpdateDocument::class)->handle($document, $refused, ['title_fr' => 'Autre']))->toThrow(AuthorizationException::class)
            ->and(fn () => app(ReplaceDocumentFile::class)->handle($document, $refused, documentPdf()))->toThrow(AuthorizationException::class)
            ->and(fn () => app(PublishDocument::class)->handle($document, $refused))->toThrow(AuthorizationException::class)
            ->and(fn () => app(UnpublishDocument::class)->handle($document, $refused))->toThrow(AuthorizationException::class)
            ->and(fn () => app(DeleteDocument::class)->handle($document, $refused))->toThrow(AuthorizationException::class);
    }

    expect($allowed->can('viewAny', Document::class))->toBeTrue()
        ->and($this->editor->can('create', Document::class))->toBeTrue()
        ->and(app(UnpublishDocument::class)->handle($document, $allowed))->toBeTrue()
        ->and($document->fresh()->is_published)->toBeFalse();
});

test('un document publié se télécharge en pièce jointe, sous le nom de son titre', function () {
    $document = Document::factory()->stored()->create(['title_fr' => 'Guide du chargeur / 2026', 'title_en' => 'Shipper guide']);

    $response = $this->get(route('documents.download', $document))->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertDownload('guide-du-chargeur-2026.pdf');
    expect($response->streamedContent())->toBe('%PDF-1.4 essai');

    $this->get('/en/documents/'.$document->uuid)->assertOk()->assertDownload('shipper-guide.pdf');
});

test('un document non publié, retiré, sans fichier ou inconnu répond 404', function () {
    $hidden = Document::factory()->stored()->unpublished()->create();
    $removed = Document::factory()->stored()->create();
    $removed->delete();
    $empty = Document::factory()->create();
    $lost = Document::factory()->stored()->create();
    Storage::disk('private')->delete($lost->path);

    foreach ([$hidden, $removed, $empty, $lost] as $document) {
        $this->get('/documents/'.$document->uuid)->assertNotFound();
    }

    $this->get('/documents/'.fake()->uuid())->assertNotFound();
    $this->get('/documents/1')->assertNotFound();
});

test('un fichier déposé avant le module reste servi depuis le disque public', function () {
    Storage::disk('public')->put('documents/ancien.pdf', '%PDF-1.4 ancien');
    $document = Document::factory()->create(['title_fr' => 'Ancien guide', 'path' => 'documents/ancien.pdf']);

    expect($document->fileDisk())->toBe('public')->and($document->isDownloadable())->toBeTrue();
    $this->get(route('documents.download', $document))->assertOk()->assertDownload('ancien-guide.pdf');
});

test('l’API donne l’adresse de téléchargement du portail', function () {
    $service = Service::factory()->create(['slug' => 'test']);
    $document = Document::factory()->stored()->for($service)->create();
    Document::factory()->for($service)->create();

    $this->getJson('/api/v1/services/test')->assertOk()
        ->assertJsonPath('data.documents.0.download_url', route('documents.download', $document))
        ->assertJsonPath('data.documents.1.download_url', null);
});

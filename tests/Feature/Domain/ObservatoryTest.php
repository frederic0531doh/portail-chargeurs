<?php

use App\Actions\Observatory\ApplyIndicatorImport;
use App\Actions\Observatory\CreatePublication;
use App\Actions\Observatory\DeleteIndicator;
use App\Actions\Observatory\DeletePublication;
use App\Actions\Observatory\PreviewIndicatorImport;
use App\Actions\Observatory\PublishPublication;
use App\Actions\Observatory\ReplacePublicationFile;
use App\Actions\Observatory\SaveIndicator;
use App\Actions\Observatory\UnpublishPublication;
use App\Actions\Observatory\UpdatePublication;
use App\Enums\PublicationKind;
use App\Enums\StaffRole;
use App\Enums\TransportMode;
use App\Exceptions\ActionRefused;
use App\Models\ActivityLog;
use App\Models\Indicator;
use App\Models\ObservatoryPublication;
use App\Models\Organization;
use App\Models\User;
use App\Support\Observatory\IndicatorSeries;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    $this->editor = User::factory()->staff(StaffRole::Editor)->create();
    $this->refusal = function (Closure $run): string {
        try {
            $run();
        } catch (ActionRefused $e) {
            return $e->errorCode;
        }

        return 'aucune erreur';
    };
    $this->csv = fn (string $content, string $name = 'indicateurs.csv') => UploadedFile::fake()->createWithContent($name, $content);
});

function publicationPdf(string $name = 'Bulletin.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF");
}

// --- Publications ---

test('publication : PDF contrôlé, créée non publiée et réservée, par un agent editor actif seulement', function () {
    $data = ['kind' => 'bulletin', 'title_fr' => 'Bulletin de janvier', 'file' => publicationPdf(), 'is_published' => true];

    expect(fn () => app(CreatePublication::class)->handle(User::factory()->staff(StaffRole::TrainingOfficer)->create(), $data))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CreatePublication::class)->handle(User::factory()->staff(StaffRole::Editor)->create(['is_active' => false]), $data))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CreatePublication::class)->handle($this->editor, [...$data, 'file' => UploadedFile::fake()->createWithContent('faux.pdf', 'pas un pdf')]))->toThrow(ValidationException::class)
        ->and(fn () => app(CreatePublication::class)->handle($this->editor, [...$data, 'file' => publicationPdf('bulletin.docx')]))->toThrow(ValidationException::class)
        ->and(fn () => app(CreatePublication::class)->handle($this->editor, [...$data, 'title_fr' => '']))->toThrow(ValidationException::class);

    $publication = app(CreatePublication::class)->handle($this->editor, $data);

    expect($publication)->is_published->toBeFalse()->is_public->toBeFalse()->kind->toBe(PublicationKind::Bulletin)
        ->mime_type->toBe('application/pdf')->original_name->toBe('Bulletin.pdf')->path->toStartWith('observatory/')
        ->and(Storage::disk('private')->exists($publication->path))->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'observatory_publication.created')->sole()->changes)->toMatchArray(['kind' => 'bulletin', 'is_public' => false]);
});

test('publication : modification, publication, remplacement du fichier, retrait', function () {
    $publication = app(CreatePublication::class)->handle($this->editor, ['kind' => 'study', 'title_fr' => 'Étude', 'file' => publicationPdf()]);

    expect(app(UpdatePublication::class)->handle($publication, $this->editor, ['is_public' => true, 'summary_fr' => 'Résumé']))->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'observatory_publication.updated')->sole()->changes)
        ->toBe(['fields' => ['summary_fr', 'is_public'], 'before' => ['is_public' => false], 'after' => ['is_public' => true]])
        ->and(app(UpdatePublication::class)->handle($publication, $this->editor, ['is_public' => true]))->toBeFalse();

    expect(app(PublishPublication::class)->handle($publication, $this->editor))->toBeTrue()
        ->and($publication->fresh()->published_at->toDateTimeString())->toBe('2027-01-10 09:00:00')
        ->and(app(PublishPublication::class)->handle($publication, $this->editor))->toBeFalse();

    $old = $publication->fresh()->path;
    app(ReplacePublicationFile::class)->handle($publication, $this->editor, publicationPdf('v2.pdf'));
    expect($publication->fresh())->uuid->toBe($publication->uuid)->is_published->toBeTrue()->path->not->toBe($old)
        ->and(Storage::disk('private')->exists($old))->toBeFalse()
        ->and(Storage::disk('private')->exists($publication->fresh()->path))->toBeTrue();

    expect(app(UnpublishPublication::class)->handle($publication, $this->editor))->toBeTrue();
    app(DeletePublication::class)->handle($publication, $this->editor);
    expect($publication->fresh()->trashed())->toBeTrue()
        ->and(Storage::disk('private')->exists($publication->fresh()->path))->toBeTrue(); // fichier conservé
});

test('publication sans fichier : refusée', function () {
    $publication = ObservatoryPublication::factory()->create(['is_published' => false, 'path' => null]);

    expect(($this->refusal)(fn () => app(PublishPublication::class)->handle($publication, $this->editor)))->toBe('observatory.file_missing');
});

test('visibilité : publique pour tous, réservée aux chargeurs connectés à l’e-mail vérifié, date de parution respectée', function () {
    $public = ObservatoryPublication::factory()->create(['is_public' => true, 'published_at' => '2027-01-01']);
    $reserved = ObservatoryPublication::factory()->create(['is_public' => false, 'published_at' => '2027-01-01']);
    $future = ObservatoryPublication::factory()->create(['is_public' => true, 'published_at' => '2027-02-01']);
    $draft = ObservatoryPublication::factory()->create(['is_published' => false]);

    $shipper = User::factory()->inOrganization(Organization::factory()->create())->create(); // structure en attente : lecteur quand même
    $unverified = User::factory()->unverified()->inOrganization(Organization::factory()->create())->create();
    $alone = User::factory()->create();

    $visible = fn (?User $user) => ObservatoryPublication::query()->visibleTo($user)->pluck('id')->sort()->values()->all();

    expect($visible(null))->toBe([$public->id])
        ->and($visible($shipper))->toBe([$public->id, $reserved->id])
        ->and($visible($unverified))->toBe([$public->id])
        ->and($visible($alone))->toBe([$public->id])
        ->and($visible($this->editor))->toBe([$public->id, $reserved->id])
        ->and($this->editor->can('view', $draft))->toBeTrue()
        ->and($shipper->can('view', $draft))->toBeFalse()
        ->and($shipper->can('view', $future))->toBeFalse();
});

test('téléchargement sur le portail : public pour tous, réservé après connexion, 404 sinon', function () {
    Storage::disk('private')->put('observatory/a.pdf', PDF_BYTES);
    $public = ObservatoryPublication::factory()->create(['title_fr' => 'Bulletin public', 'path' => 'observatory/a.pdf', 'is_public' => true]);
    $reserved = ObservatoryPublication::factory()->create(['path' => 'observatory/a.pdf', 'is_public' => false]);
    $draft = ObservatoryPublication::factory()->create(['path' => 'observatory/a.pdf', 'is_published' => false]);

    $this->get(route('observatory.publications.download', $public))->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename=bulletin-public.pdf');
    $this->get(route('observatory.publications.download', $reserved))->assertRedirect(route('login'));
    $this->get(route('observatory.publications.download', $draft))->assertNotFound();

    $this->actingAs(User::factory()->inOrganization(Organization::factory()->verified()->create())->create());
    $this->get(route('observatory.publications.download', $reserved))->assertOk();
    $this->get(route('observatory.publications.download', $draft))->assertNotFound();
});

// --- Indicateurs ---

test('saisie, modification et suppression d’un indicateur ; une valeur par mode, clé et période', function () {
    $data = ['mode' => 'port', 'key' => 'trafic_conteneurs', 'label_fr' => 'Trafic conteneurs', 'unit' => 'EVP', 'period' => '2026-11', 'value' => '1 234,5'];

    expect(fn () => app(SaveIndicator::class)->handle(User::factory()->staff(StaffRole::TrainingOfficer)->create(), $data))->toThrow(AuthorizationException::class)
        ->and(fn () => app(SaveIndicator::class)->handle($this->editor, [...$data, 'period' => '2026-13']))->toThrow(ValidationException::class)
        ->and(fn () => app(SaveIndicator::class)->handle($this->editor, [...$data, 'value' => '12,34567']))->toThrow(ValidationException::class)
        ->and(fn () => app(SaveIndicator::class)->handle($this->editor, [...$data, 'key' => 'Trafic conteneurs']))->toThrow(ValidationException::class);

    $indicator = app(SaveIndicator::class)->handle($this->editor, $data);
    expect($indicator)->mode->toBe(TransportMode::Port)->value->toBe('1234.5000')->uuid->not->toBeNull()
        ->and(ActivityLog::query()->where('action', 'indicator.created')->sole()->changes)->toBe(['mode' => 'port', 'key' => 'trafic_conteneurs', 'period' => '2026-11']);

    expect(fn () => app(SaveIndicator::class)->handle($this->editor, [...$data, 'mode' => 'Portuaire']))->toThrow(ValidationException::class);

    app(SaveIndicator::class)->handle($this->editor, [...$data, 'value' => '1300'], $indicator);
    expect($indicator->fresh()->value)->toBe('1300.0000')
        ->and(ActivityLog::query()->where('action', 'indicator.updated')->sole()->changes['fields'])->toBe(['value']);

    app(DeleteIndicator::class)->handle($indicator, $this->editor);
    expect(Indicator::query()->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'indicator.deleted')->sole()->changes)->toBe(['mode' => 'port', 'key' => 'trafic_conteneurs', 'period' => '2026-11']);
});

test('import CSV : aperçu (valides, erreurs par ligne, remplacements), puis enregistrement de l’aperçu seul', function () {
    Indicator::factory()->create(['mode' => 'road', 'key' => 'camions', 'period' => '2026-10', 'value' => 10]);
    $content = "mode;key;label_fr;period;value;unit\n"
        ."road;camions;Camions entrés;2026-10;12,5;camions\n"   // remplace 10
        ."routier;camions;Camions entrés;2026-11;1 300;camions\n" // nouveau, mode en français
        ."air;camions;Camions;2026-11;3;\n"                     // mode inconnu
        ."road;camions;Camions;2026-13;3;\n"                    // période invalide
        ."\n"
        ."road;camions;Camions;2026-11;4;camions\n"             // doublon de la ligne 3
        ."road;camions;Camions\n";                              // colonnes manquantes

    $preview = app(PreviewIndicatorImport::class)->handle($this->editor, ($this->csv)($content));

    expect($preview->delimiter)->toBe(';')->and($preview->encoding)->toBe('UTF-8')
        ->and(array_column($preview->rows, 'line'))->toBe([2, 3])
        ->and($preview->rows[0])->toMatchArray(['mode' => 'road', 'value' => '12.5000', 'previous' => '10.0000'])
        ->and($preview->rows[1])->toMatchArray(['mode' => 'road', 'period' => '2026-11', 'value' => '1300.0000', 'previous' => null])
        ->and(array_keys($preview->errors))->toBe([4, 5, 7, 8])
        ->and($preview->errors[7][0])->toContain('ligne 3')
        ->and($preview->replacements())->toHaveCount(1)
        ->and($preview->summary())->toMatchArray(['rows' => 2, 'created' => 1, 'replaced' => 1, 'errors' => 4])
        ->and(Indicator::query()->count())->toBe(1);

    // Un autre agent ne peut pas enregistrer cet aperçu.
    expect(($this->refusal)(fn () => app(ApplyIndicatorImport::class)->handle(User::factory()->staff(StaffRole::Editor)->create(), $preview->token)))->toBe('observatory.import_expired');

    expect(app(ApplyIndicatorImport::class)->handle($this->editor, $preview->token))->toBe(['created' => 1, 'replaced' => 1])
        ->and(Indicator::query()->where('period', '2026-10')->sole()->value)->toBe('12.5000')
        ->and(Indicator::query()->where('period', '2026-11')->sole()->value)->toBe('1300.0000')
        ->and(ActivityLog::query()->where('action', 'indicators.imported')->sole()->changes)->toBe(['created' => 1, 'replaced' => 1, 'errors' => 4]);

    // Un aperçu ne sert qu'une fois.
    expect(($this->refusal)(fn () => app(ApplyIndicatorImport::class)->handle($this->editor, $preview->token)))->toBe('observatory.import_expired');
});

test('import CSV : une valeur changée depuis l’aperçu fait tout refuser', function () {
    $existing = Indicator::factory()->create(['mode' => 'maritime', 'key' => 'escales', 'period' => '2026-10', 'value' => 10]);
    $preview = app(PreviewIndicatorImport::class)->handle($this->editor, ($this->csv)("mode;key;label_fr;period;value\nmaritime;escales;Escales;2026-10;11\nmaritime;escales;Escales;2026-11;12\n"));

    $existing->forceFill(['value' => 15])->save();

    expect(($this->refusal)(fn () => app(ApplyIndicatorImport::class)->handle($this->editor, $preview->token)))->toBe('observatory.import_outdated')
        ->and(Indicator::query()->count())->toBe(1)
        ->and($existing->fresh()->value)->toBe('15.0000');
});

test('import CSV : BOM, séparateur virgule, Windows-1252 et en-tête dans le désordre', function () {
    $preview = app(PreviewIndicatorImport::class)->handle($this->editor, ($this->csv)("\xEF\xBB\xBFKey,Mode,Period,Value,Label_FR\nescales,maritime,2026-09,\"7,5\",Escales\n"));
    expect($preview->encoding)->toBe('UTF-8')->and($preview->delimiter)->toBe(',')
        ->and($preview->errors)->toBe([])
        ->and($preview->rows[0])->toMatchArray(['key' => 'escales', 'mode' => 'maritime', 'value' => '7.5000', 'label_fr' => 'Escales']);

    $latin = mb_convert_encoding("mode;key;label_fr;period;value\nport;quai;Durée à quai;2026-09;2\n", 'Windows-1252', 'UTF-8');
    $preview = app(PreviewIndicatorImport::class)->handle($this->editor, ($this->csv)($latin));
    expect($preview->encoding)->toBe('Windows-1252')->and($preview->rows[0]['label_fr'])->toBe('Durée à quai');
});

test('import CSV : en-tête invalide, fichier trop grand ou trop long, rien d’enregistrable', function () {
    $preview = app(PreviewIndicatorImport::class)->handle($this->editor, ($this->csv)("mode;cle;label_fr;period;value\nroad;a;A;2026-01;1\n"));
    expect($preview->fileErrors)->toHaveCount(1)->and($preview->canBeApplied())->toBeFalse()
        ->and(($this->refusal)(fn () => app(ApplyIndicatorImport::class)->handle($this->editor, $preview->token)))->toBe('observatory.import_expired');

    config(['portail.observatory.import_max_rows' => 2]);
    $preview = app(PreviewIndicatorImport::class)->handle($this->editor, ($this->csv)("mode;key;label_fr;period;value\nroad;a;A;2026-01;1\nroad;a;A;2026-02;1\nroad;a;A;2026-03;1\n"));
    expect($preview->fileErrors[0])->toContain('2');

    config(['portail.observatory.import_max_kb' => 1]);
    expect(fn () => app(PreviewIndicatorImport::class)->handle($this->editor, UploadedFile::fake()->create('gros.csv', 5)))->toThrow(ValidationException::class)
        ->and(fn () => app(PreviewIndicatorImport::class)->handle($this->editor, ($this->csv)('x', 'image.png')))->toThrow(ValidationException::class)
        ->and(fn () => app(PreviewIndicatorImport::class)->handle(User::factory()->staff(StaffRole::Support)->create(), ($this->csv)('x')))->toThrow(AuthorizationException::class);
});

test('séries publiques par mode et par indicateur', function () {
    Indicator::factory()->create(['mode' => 'road', 'key' => 'camions', 'label_fr' => 'Ancien libellé', 'period' => '2026-09', 'value' => 1]);
    Indicator::factory()->create(['mode' => 'road', 'key' => 'camions', 'label_fr' => 'Camions', 'unit' => 'u', 'period' => '2026-10', 'value' => 2.5]);
    Indicator::factory()->create(['mode' => 'port', 'key' => 'evp', 'label_fr' => 'EVP', 'period' => '2026-10', 'value' => 3]);

    $series = IndicatorSeries::get();
    expect($series)->toHaveCount(2)
        ->and($series[0])->toMatchArray(['key' => 'evp', 'mode' => TransportMode::Port])
        ->and($series[1])->toMatchArray(['key' => 'camions', 'label' => 'Camions', 'unit' => 'u', 'points' => [['period' => '2026-09', 'value' => 1.0], ['period' => '2026-10', 'value' => 2.5]]])
        ->and(IndicatorSeries::get(TransportMode::Road, from: '2026-10')->sole()['points'])->toBe([['period' => '2026-10', 'value' => 2.5]]);
});

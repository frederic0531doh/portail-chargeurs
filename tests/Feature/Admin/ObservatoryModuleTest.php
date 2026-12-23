<?php

use App\Actions\Observatory\PreviewIndicatorImport;
use App\Enums\PublicationKind;
use App\Enums\StaffRole;
use App\Enums\TransportMode;
use App\Models\ActivityLog;
use App\Models\Indicator;
use App\Models\ObservatoryPublication;
use App\Models\User;
use App\Support\Admin\UploadLimit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    $this->editor = confirmedAgent(StaffRole::Editor);
});

function adminObservatoryLogged(string $action, User $by): bool
{
    return ActivityLog::query()->where('action', $action)->where('user_id', $by->id)->exists();
}

function adminObservatoryPdf(string $name = 'Bulletin.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%%EOF");
}

/** @return array<string, mixed> */
function adminPublicationForm(array $overrides = []): array
{
    return [...['kind' => 'bulletin', 'title_fr' => 'Bulletin saisi', 'title_en' => '', 'summary_fr' => '', 'summary_en' => '', 'published_at' => '', 'is_public' => '0'], ...$overrides];
}

function adminIndicatorCsv(string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent('indicateurs.csv', $content);
}

test('un éditeur dépose une publication réservée, non publiée, puis la publie, la retire et la supprime', function () {
    $this->actingAs($this->editor);

    $this->get(route('admin.observatory.publications.create'))->assertOk()->assertSee('Réservée aux chargeurs');
    $this->post(route('admin.observatory.publications.store'), [...adminPublicationForm(), 'file' => adminObservatoryPdf()])->assertSessionHas('success');

    $publication = ObservatoryPublication::query()->sole();
    expect($publication)->is_published->toBeFalse()->is_public->toBeFalse()->kind->toBe(PublicationKind::Bulletin)
        ->and($publication->hasFile())->toBeTrue()
        ->and(adminObservatoryLogged('observatory_publication.created', $this->editor))->toBeTrue();

    $this->get(route('admin.observatory.publications.show', $publication))->assertOk()->assertSee('Bulletin.pdf')->assertSee('Réservée aux chargeurs connectés');
    $this->get(route('admin.observatory.publications.download', $publication))->assertOk();

    $this->put(route('admin.observatory.publications.update', $publication), adminPublicationForm(['title_fr' => 'Bulletin n° 1', 'is_public' => '1']))
        ->assertSessionHas('success', 'Publication enregistrée.');
    expect($publication->fresh())->title_fr->toBe('Bulletin n° 1')->is_public->toBeTrue();

    $this->post(route('admin.observatory.publications.publish', $publication))->assertSessionHas('success', 'Publication publiée : elle est proposée à tous les visiteurs.');
    expect($publication->fresh())->is_published->toBeTrue()->published_at->not->toBeNull();

    $this->post(route('admin.observatory.publications.unpublish', $publication))->assertSessionHas('success');
    expect($publication->fresh()->is_published)->toBeFalse()->and(adminObservatoryLogged('observatory_publication.unpublished', $this->editor))->toBeTrue();

    $this->delete(route('admin.observatory.publications.destroy', $publication))->assertRedirect(route('admin.observatory.index'));
    expect(ObservatoryPublication::query()->count())->toBe(0)->and(adminObservatoryLogged('observatory_publication.deleted', $this->editor))->toBeTrue();
});

test('le dépôt signale le titre manquant, un fichier qui n’est pas un PDF et un fichier refusé par PHP', function () {
    $this->actingAs($this->editor)->from(route('admin.observatory.publications.create'))
        ->post(route('admin.observatory.publications.store'), [...adminPublicationForm(['title_fr' => ' ']), 'file' => adminObservatoryPdf()])
        ->assertRedirect(route('admin.observatory.publications.create'))->assertSessionHasErrors('title_fr');

    $this->post(route('admin.observatory.publications.store'), [...adminPublicationForm(), 'file' => UploadedFile::fake()->createWithContent('b.pdf', 'MZ'.str_repeat("\0", 64))])
        ->assertSessionHasErrors('file');

    $file = new UploadedFile('', 'gros.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);
    $this->post(route('admin.observatory.publications.store'), [...adminPublicationForm(), 'file' => $file])
        ->assertSessionHasErrors(['file' => UploadLimit::uploadFailedMessage($file)]);

    expect(ObservatoryPublication::query()->count())->toBe(0);
});

test('un envoi plus gros que post_max_size rouvre le formulaire de la publication', function () {
    $max = UploadLimit::iniBytes('post_max_size');

    if ($max <= 0) {
        $this->markTestSkipped('post_max_size sans limite.');
    }

    $this->actingAs($this->editor)->call('POST', route('admin.observatory.publications.store'), [], [], [], [
        'CONTENT_LENGTH' => $max + 1,
        'HTTP_REFERER' => route('admin.observatory.publications.create'),
    ])->assertRedirect(route('admin.observatory.publications.create', ['envoi' => 'trop-volumineux']));

    $this->get(route('admin.observatory.publications.create', ['envoi' => 'trop-volumineux']))->assertSee('Envoi refusé par le serveur', false);
});

test('le fichier d’une publication se remplace, et publier sans fichier est refusé en message', function () {
    $publication = ObservatoryPublication::factory()->create(['is_published' => false, 'path' => null]);
    $this->actingAs($this->editor);

    $this->get(route('admin.observatory.publications.show', $publication))->assertSee(__('domain.observatory_file_missing'));
    $this->post(route('admin.observatory.publications.publish', $publication))->assertSessionHas('error', __('domain.observatory_file_missing'));
    expect($publication->fresh()->is_published)->toBeFalse();

    $this->put(route('admin.observatory.publications.file', $publication), ['file' => adminObservatoryPdf('Nouveau.pdf')])->assertSessionHas('success', 'Fichier remplacé.');
    expect($publication->fresh())->original_name->toBe('Nouveau.pdf')->and($publication->fresh()->hasFile())->toBeTrue()
        ->and(adminObservatoryLogged('observatory_publication.file_replaced', $this->editor))->toBeTrue();
});

test('la liste des indicateurs filtre par mode, indicateur et période', function () {
    Indicator::factory()->create(['mode' => TransportMode::Road, 'key' => 'trafic', 'label_fr' => 'Trafic routier', 'period' => '2026-11', 'value' => '1250.5']);
    Indicator::factory()->create(['mode' => TransportMode::Port, 'key' => 'escales', 'label_fr' => 'Escales', 'period' => '2026-06', 'value' => '42']);
    $this->actingAs($this->editor);

    $this->get(route('admin.observatory.indicators.index'))->assertOk()->assertSee('Trafic routier')->assertSee('Escales')->assertSee("1\u{202F}250,5");
    $this->get(route('admin.observatory.indicators.index', ['mode' => 'port']))->assertSeeHtml('<span class="block text-sm font-normal text-base-content/70">escales</span>')->assertDontSeeHtml('<span class="block text-sm font-normal text-base-content/70">trafic</span>');
    $this->get(route('admin.observatory.indicators.index', ['indicateur' => 'trafic']))->assertSeeHtml('<span class="block text-sm font-normal text-base-content/70">trafic</span>')->assertDontSeeHtml('<span class="block text-sm font-normal text-base-content/70">escales</span>');
    $this->get(route('admin.observatory.indicators.index', ['du' => '2026-10']))->assertSeeHtml('<span class="block text-sm font-normal text-base-content/70">trafic</span>')->assertDontSeeHtml('<span class="block text-sm font-normal text-base-content/70">escales</span>');
});

test('un éditeur saisit, modifie et supprime une valeur ; un doublon est signalé', function () {
    $this->actingAs($this->editor);
    $form = ['mode' => 'road', 'key' => 'trafic', 'label_fr' => 'Trafic', 'label_en' => '', 'unit' => 'camions', 'period' => '2026-11', 'value' => '1 250,5', 'source' => ''];

    $this->post(route('admin.observatory.indicators.store'), $form)->assertSessionHas('success');
    $indicator = Indicator::query()->sole();
    expect($indicator->value)->toBe('1250.5000')->and(adminObservatoryLogged('indicator.created', $this->editor))->toBeTrue();

    $this->get(route('admin.observatory.indicators.edit', $indicator))->assertOk()->assertSee('1250,5');
    $this->post(route('admin.observatory.indicators.store'), $form)->assertSessionHasErrors(['period' => __('domain.indicator_exists')]);
    $this->post(route('admin.observatory.indicators.store'), [...$form, 'period' => '2026-13', 'value' => 'beaucoup'])
        ->assertSessionHasErrors(['period' => __('domain.indicator_period'), 'value' => __('domain.indicator_value')]);

    $this->put(route('admin.observatory.indicators.update', $indicator), [...$form, 'value' => '1300'])->assertSessionHas('success');
    expect($indicator->fresh()->value)->toBe('1300.0000')->and(adminObservatoryLogged('indicator.updated', $this->editor))->toBeTrue();
    $this->put(route('admin.observatory.indicators.update', $indicator), [...$form, 'value' => '1300'])->assertSessionHas('info', 'Aucune modification.');

    $this->get(route('admin.observatory.indicators.index'))->assertSee('La suppression est définitive');
    $this->delete(route('admin.observatory.indicators.destroy', $indicator))->assertSessionHas('success');
    expect(Indicator::query()->count())->toBe(0)->and(adminObservatoryLogged('indicator.deleted', $this->editor))->toBeTrue();
});

test('l’import montre l’aperçu, ses erreurs et ses remplacements, puis enregistre les lignes valides', function () {
    Indicator::factory()->create(['mode' => TransportMode::Road, 'key' => 'trafic', 'label_fr' => 'Trafic', 'period' => '2026-10', 'value' => '100']);
    $this->actingAs($this->editor);

    $this->get(route('admin.observatory.indicators.import'))->assertOk()->assertSee('mode;key;label_fr;period;value;label_en;unit;source');

    $csv = "mode;key;label_fr;period;value\nroad;trafic;Trafic;2026-10;120,5\nport;escales;Escales;2026-10;42\nroad;trafic;Trafic;2026-13;5\n";
    $response = $this->post(route('admin.observatory.indicators.preview'), ['file' => adminIndicatorCsv($csv)])->assertOk()
        ->assertSee('Aperçu de « indicateurs.csv »')->assertSee('Valeurs remplacées')->assertSee('120,5')
        ->assertSee(__('domain.indicator_period'))->assertSee('Enregistrer 2 lignes');
    expect(Indicator::query()->count())->toBe(1);

    preg_match('/name="token" value="([^"]+)"/', $response->getContent(), $match);
    $this->post(route('admin.observatory.indicators.apply'), ['token' => $match[1]])
        ->assertRedirect(route('admin.observatory.indicators.index'))
        ->assertSessionHas('success', 'Import enregistré : 1 ligne créée, 1 ligne remplacée.');

    expect(Indicator::query()->count())->toBe(2)
        ->and(Indicator::query()->where('key', 'trafic')->value('value'))->toBe('120.5000')
        ->and(adminObservatoryLogged('indicators.imported', $this->editor))->toBeTrue();

    $this->post(route('admin.observatory.indicators.apply'), ['token' => $match[1]])
        ->assertRedirect(route('admin.observatory.indicators.import'))->assertSessionHas('error', __('domain.observatory_import_expired'));
});

test('un en-tête invalide bloque l’enregistrement, et un fichier non CSV est refusé', function () {
    $this->actingAs($this->editor);

    $this->post(route('admin.observatory.indicators.preview'), ['file' => adminIndicatorCsv("indicateur;valeur\ntrafic;3\n")])->assertOk()
        ->assertSee('Le fichier ne peut pas être importé')->assertSee('Aucune ligne valide à enregistrer.');

    $this->post(route('admin.observatory.indicators.preview'), ['file' => UploadedFile::fake()->createWithContent('a.pdf', '%PDF')])
        ->assertSessionHasErrors(['file' => 'Le fichier doit être au format CSV (extension .csv ou .txt).']);
});

test('une valeur changée depuis l’aperçu, ou un aperçu échu, n’enregistre rien', function () {
    $indicator = Indicator::factory()->create(['mode' => TransportMode::Road, 'key' => 'trafic', 'label_fr' => 'Trafic', 'period' => '2026-10', 'value' => '100']);
    $this->actingAs($this->editor);
    $token = fn () => preg_match('/name="token" value="([^"]+)"/', $this->post(route('admin.observatory.indicators.preview'), [
        'file' => adminIndicatorCsv("mode;key;label_fr;period;value\nroad;trafic;Trafic;2026-10;150\nroad;fret;Fret;2026-10;7\n"),
    ])->getContent(), $match) ? $match[1] : null;

    $first = $token();
    $indicator->update(['value' => '110']);
    $this->post(route('admin.observatory.indicators.apply'), ['token' => $first])
        ->assertRedirect(route('admin.observatory.indicators.import'))->assertSessionHas('error', __('domain.observatory_import_outdated'));
    expect(Indicator::query()->count())->toBe(1)->and($indicator->fresh()->value)->toBe('110.0000');

    $second = $token();
    Cache::forget(PreviewIndicatorImport::CACHE_PREFIX.$second);
    $this->post(route('admin.observatory.indicators.apply'), ['token' => $second])->assertSessionHas('error', __('domain.observatory_import_expired'));
    expect(Indicator::query()->count())->toBe(1);
});

test('un agent de la formation ou un agent BSC reçoit 403 sur chaque route, un invité va à la connexion', function () {
    $publication = ObservatoryPublication::factory()->create();
    $indicator = Indicator::factory()->create();
    $routes = [
        ['get', route('admin.observatory.index')],
        ['get', route('admin.observatory.publications.create')],
        ['post', route('admin.observatory.publications.store')],
        ['get', route('admin.observatory.publications.show', $publication)],
        ['get', route('admin.observatory.publications.download', $publication)],
        ['get', route('admin.observatory.publications.edit', $publication)],
        ['put', route('admin.observatory.publications.update', $publication)],
        ['put', route('admin.observatory.publications.file', $publication)],
        ['post', route('admin.observatory.publications.publish', $publication)],
        ['post', route('admin.observatory.publications.unpublish', $publication)],
        ['delete', route('admin.observatory.publications.destroy', $publication)],
        ['get', route('admin.observatory.indicators.index')],
        ['get', route('admin.observatory.indicators.create')],
        ['post', route('admin.observatory.indicators.store')],
        ['get', route('admin.observatory.indicators.edit', $indicator)],
        ['put', route('admin.observatory.indicators.update', $indicator)],
        ['delete', route('admin.observatory.indicators.destroy', $indicator)],
        ['get', route('admin.observatory.indicators.import')],
        ['post', route('admin.observatory.indicators.preview')],
        ['post', route('admin.observatory.indicators.apply')],
    ];

    foreach ($routes as [$method, $url]) {
        $this->{$method}($url)->assertRedirect(route('admin.login'));
    }

    foreach ([StaffRole::TrainingOfficer, StaffRole::BscOfficer] as $role) {
        $this->actingAs(confirmedAgent($role));

        foreach ($routes as [$method, $url]) {
            expect($this->{$method}($url)->status())->toBe(403, $role->value.' '.$method.' '.$url);
        }
    }

    expect(ObservatoryPublication::query()->count())->toBe(1)->and(Indicator::query()->count())->toBe(1);
});

test('le super administrateur ouvre le module', function () {
    $this->actingAs(confirmedAgent(StaffRole::SuperAdmin))->get(route('admin.observatory.index'))->assertOk()->assertSee('Nouvelle publication');
});

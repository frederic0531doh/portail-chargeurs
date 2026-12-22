<?php

use App\Actions\Service\DeleteFaq;
use App\Actions\Service\LinkServiceDocument;
use App\Actions\Service\PublishFaq;
use App\Actions\Service\PublishService;
use App\Actions\Service\ReorderFaqs;
use App\Actions\Service\ReorderServices;
use App\Actions\Service\SaveFaq;
use App\Actions\Service\SaveServiceRequirements;
use App\Actions\Service\SaveServiceSteps;
use App\Actions\Service\UnlinkServiceDocument;
use App\Actions\Service\UnpublishFaq;
use App\Actions\Service\UnpublishService;
use App\Actions\Service\UpdateService;
use App\Enums\BscDocumentKind;
use App\Enums\ServiceCategory;
use App\Enums\StaffRole;
use App\Exceptions\ActionRefused;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\Faq;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequirement;
use App\Models\ServiceStep;
use App\Models\User;
use App\Support\Bsc\RequiredDocuments;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->editor = User::factory()->staff(StaffRole::Editor)->create();
    $this->bsc = Service::factory()->create(['slug' => 'bsc', 'code' => 'BSC', 'position' => 1, 'icon' => 'bsc'])->fresh();
    $this->dut = Service::factory()->create(['slug' => 'dut', 'code' => 'DUT', 'position' => 2, 'icon' => 'dut']);
    $this->fret = Service::factory()->create(['slug' => 'fret', 'code' => 'FRET', 'position' => 3, 'icon' => 'fret', 'is_published' => false]);
});

/** Code d'une erreur métier levée par `$run`. */
function catalogRefusal(Closure $run): string
{
    try {
        $run();
    } catch (ActionRefused $e) {
        return $e->errorCode;
    }

    return 'aucune erreur';
}

/**
 * Champs en erreur de validation levée par `$run`.
 *
 * @return list<string>
 */
function catalogErrors(Closure $run): array
{
    try {
        $run();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

/** @return array<string, mixed>|null modifications de la dernière entrée du journal pour cette action */
function catalogLog(string $action): ?array
{
    return ActivityLog::query()->where('action', $action)->latest('id')->first()?->changes;
}

test('les fiches services sont réservées aux éditeurs et aux super administrateurs', function () {
    $shipper = User::factory()->inOrganization(Organization::factory()->verified()->create())->create();
    $abilities = fn (User $user) => [
        Gate::forUser($user)->allows('viewAny', Service::class),
        Gate::forUser($user)->allows('update', $this->bsc),
        Gate::forUser($user)->allows('publish', $this->bsc),
        Gate::forUser($user)->allows('reorder', Service::class),
    ];

    expect($abilities($this->editor))->toBe([true, true, true, true])
        ->and($abilities(User::factory()->staff(StaffRole::SuperAdmin)->create()))->toBe([true, true, true, true])
        ->and($abilities(User::factory()->staff(StaffRole::BscOfficer)->create()))->toBe([false, false, false, false])
        ->and($abilities($shipper))->toBe([false, false, false, false])
        ->and($abilities(User::factory()->staff(StaffRole::Editor)->create(['is_active' => false])))->toBe([false, false, false, false]);
});

test('un agent BSC ne peut rien écrire dans les fiches', function (Closure $run) {
    $officer = User::factory()->staff(StaffRole::BscOfficer)->create();
    $faq = Faq::factory()->create(['service_id' => $this->bsc->id, 'position' => 1]);
    $document = Document::factory()->create();

    expect(fn () => $run($officer, $faq, $document))->toThrow(AuthorizationException::class)
        ->and(ActivityLog::query()->count())->toBe(0);
})->with([
    'textes' => [fn (User $by) => app(UpdateService::class)->handle(test()->bsc, $by, ['title_fr' => 'Autre'])],
    'ordre' => [fn (User $by) => app(ReorderServices::class)->handle($by, [test()->dut->uuid, test()->bsc->uuid, test()->fret->uuid])],
    'publication' => [fn (User $by) => app(PublishService::class)->handle(test()->fret, $by)],
    'dépublication' => [fn (User $by) => app(UnpublishService::class)->handle(test()->bsc, $by)],
    'étapes' => [fn (User $by) => app(SaveServiceSteps::class)->handle(test()->bsc, $by, [])],
    'pièces' => [fn (User $by) => app(SaveServiceRequirements::class)->handle(test()->bsc, $by, [])],
    'question' => [fn (User $by) => app(SaveFaq::class)->handle(null, $by, ['question_fr' => 'Q ?', 'answer_fr' => 'R.'], test()->bsc)],
    'retrait de question' => [fn (User $by, Faq $faq) => app(DeleteFaq::class)->handle($faq, $by)],
    'ordre des questions' => [fn (User $by, Faq $faq) => app(ReorderFaqs::class)->handle(test()->bsc, $by, [$faq->uuid])],
    'publication de question' => [fn (User $by, Faq $faq) => app(UnpublishFaq::class)->handle($faq, $by)],
    'document' => [fn (User $by, Faq $faq, Document $document) => app(LinkServiceDocument::class)->handle(test()->bsc, $document, $by)],
]);

test('modifier les textes d’une fiche sans toucher à son adresse, son sigle ni sa catégorie', function () {
    $changed = app(UpdateService::class)->handle($this->bsc, $this->editor, [
        'title_fr' => 'BSC en ligne', 'title_en' => 'Online BSC', 'summary_fr' => 'Résumé', 'body_en' => 'Body',
        'audience_fr' => 'Importateurs', 'access_note_fr' => 'Demande : compte requis', 'fee_note' => '[à fournir]',
        'delay_note' => '[à fournir]', 'requires_account' => false, 'icon' => 'otl',
        'slug' => 'autre', 'code' => 'AUTRE', 'category' => ServiceCategory::Support->value, 'position' => 9, 'is_published' => false,
    ]);

    expect($changed)->toBeTrue()
        ->and($this->bsc->refresh())
        ->slug->toBe('bsc')->code->toBe('BSC')->category->toBe(ServiceCategory::Online)->position->toBe(1)->is_published->toBeTrue()
        ->title_fr->toBe('BSC en ligne')->title_en->toBe('Online BSC')->requires_account->toBeFalse()->icon->toBe('otl')
        ->and(catalogLog('service.updated'))->toMatchArray([
            'before' => ['icon' => 'bsc', 'requires_account' => true],
            'after' => ['requires_account' => false, 'icon' => 'otl'],
        ])
        ->and(catalogLog('service.updated')['fields'])->toContain('title_fr', 'body_en', 'fee_note')->not->toContain('slug', 'code');

    expect(app(UpdateService::class)->handle($this->bsc, $this->editor, ['title_fr' => 'BSC en ligne']))->toBeFalse()
        ->and(ActivityLog::query()->where('action', 'service.updated')->count())->toBe(1);
});

test('les textes et réglages d’une fiche sont contrôlés', function () {
    Storage::fake('public');
    Storage::disk('public')->put('services/bsc.jpg', 'image');
    $update = fn (array $data) => catalogErrors(fn () => app(UpdateService::class)->handle($this->bsc, $this->editor, $data));

    expect($update(['title_fr' => '']))->toBe(['title_fr'])
        ->and($update(['icon' => 'dash']))->toBe(['icon'])
        ->and($update(['requires_account' => 'peut-être']))->toBe(['requires_account'])
        ->and($update(['summary_fr' => str_repeat('a', 2001)]))->toBe(['summary_fr'])
        ->and($update(['cover_path' => 'services/absente.jpg']))->toBe(['cover_path'])
        ->and($update(['cover_path' => '../.env']))->toBe(['cover_path'])
        ->and($update(['cover_path' => 'services/bsc.jpg']))->toBe([])
        ->and($this->bsc->refresh()->cover_path)->toBe('services/bsc.jpg')
        ->and($update(['cover_path' => null]))->toBe([])
        ->and($this->bsc->refresh()->cover_path)->toBeNull();
});

test('ordonner les fiches avec la liste complète, sans doublon', function () {
    $reorder = fn (array $uuids) => app(ReorderServices::class)->handle($this->editor, $uuids);

    expect($reorder([$this->fret->uuid, strtoupper($this->bsc->uuid), $this->dut->uuid]))->toBeTrue()
        ->and(Service::query()->orderBy('position')->pluck('slug')->all())->toBe(['fret', 'bsc', 'dut'])
        ->and(Service::query()->orderBy('position')->pluck('position')->all())->toBe([1, 2, 3])
        ->and(catalogLog('services.reordered'))->toBe(['before' => ['bsc', 'dut', 'fret'], 'after' => ['fret', 'bsc', 'dut']])
        ->and($reorder([$this->fret->uuid, $this->bsc->uuid, $this->dut->uuid]))->toBeFalse()
        ->and(ActivityLog::query()->where('action', 'services.reordered')->count())->toBe(1);

    expect(catalogErrors(fn () => $reorder([$this->fret->uuid, $this->bsc->uuid])))->toBe(['uuids'])
        ->and(catalogErrors(fn () => $reorder([$this->fret->uuid, $this->bsc->uuid, $this->bsc->uuid])))->toContain('uuids.2')
        ->and(catalogErrors(fn () => $reorder([$this->fret->uuid, $this->bsc->uuid, $this->dut->uuid, (string) Str::uuid()])))->toBe(['uuids'])
        ->and(catalogErrors(fn () => $reorder([])))->toBe(['uuids'])
        ->and(Service::query()->orderBy('position')->pluck('slug')->all())->toBe(['fret', 'bsc', 'dut']);
});

test('publier et dépublier une fiche', function () {
    expect(app(PublishService::class)->handle($this->fret, $this->editor))->toBeTrue()
        ->and($this->fret->refresh()->is_published)->toBeTrue()
        ->and(catalogLog('service.published'))->toBe(['from' => 'unpublished', 'to' => 'published'])
        ->and(app(PublishService::class)->handle($this->fret, $this->editor))->toBeFalse()
        ->and(app(UnpublishService::class)->handle($this->fret, $this->editor))->toBeTrue()
        ->and($this->fret->refresh()->is_published)->toBeFalse()
        ->and(catalogLog('service.unpublished'))->toBe(['from' => 'published', 'to' => 'unpublished'])
        ->and(ActivityLog::query()->whereIn('action', ['service.published', 'service.unpublished'])->count())->toBe(2);
});

test('enregistrer les étapes : ajout, modification, retrait et ordre', function () {
    $first = ServiceStep::factory()->create(['service_id' => $this->bsc->id, 'position' => 1, 'title_fr' => 'Créer un compte']);
    $second = ServiceStep::factory()->create(['service_id' => $this->bsc->id, 'position' => 2, 'title_fr' => 'Saisir la demande']);
    $third = ServiceStep::factory()->create(['service_id' => $this->bsc->id, 'position' => 3, 'title_fr' => '[à fournir]']);

    $changed = app(SaveServiceSteps::class)->handle($this->bsc, $this->editor, [
        ['uuid' => $second->uuid, 'title_fr' => 'Saisir la demande', 'requires_account' => true],
        ['title_fr' => 'Payer en ligne', 'title_en' => 'Pay online', 'text_fr' => '[à fournir]', 'requires_account' => false],
        ['uuid' => strtoupper($first->uuid), 'title_fr' => 'Créer votre compte'],
    ]);

    $steps = $this->bsc->steps()->get();
    $added = $steps->firstWhere('title_fr', 'Payer en ligne');
    expect($changed)->toBeTrue()
        ->and($steps->map(fn (ServiceStep $step) => [$step->position, $step->title_fr])->all())
        ->toBe([[1, 'Saisir la demande'], [2, 'Payer en ligne'], [3, 'Créer votre compte']])
        ->and($added->uuid)->not->toBeNull()->and($added->requires_account)->toBeFalse()
        ->and(ServiceStep::query()->whereKey($third->id)->exists())->toBeFalse()
        ->and(catalogLog('service.steps_updated'))->toBe([
            'added' => 1, 'updated' => 2, 'removed' => 1,
            'before' => [$first->uuid, $second->uuid, $third->uuid],
            'after' => [$second->uuid, $added->uuid, $first->uuid],
        ]);

    expect(app(SaveServiceSteps::class)->handle($this->bsc, $this->editor, $steps->map->only(['uuid', 'title_fr'])->all()))->toBeFalse();
});

test('les étapes sont contrôlées et restent celles de la fiche', function () {
    $own = ServiceStep::factory()->create(['service_id' => $this->bsc->id]);
    $other = ServiceStep::factory()->create(['service_id' => $this->dut->id]);
    $save = fn (array $steps) => catalogErrors(fn () => app(SaveServiceSteps::class)->handle($this->bsc, $this->editor, $steps));

    expect($save([['uuid' => $own->uuid, 'title_fr' => '']]))->toBe(['steps.0.title_fr'])
        ->and($save([['uuid' => $other->uuid, 'title_fr' => 'Volée']]))->toBe(['steps.0.uuid'])
        ->and($save([['uuid' => $own->uuid, 'title_fr' => 'A'], ['uuid' => $own->uuid, 'title_fr' => 'B']]))->toContain('steps.1.uuid')
        ->and($save([['uuid' => 'pas-un-uuid', 'title_fr' => 'A']]))->toBe(['steps.0.uuid'])
        ->and($other->refresh()->service_id)->toBe($this->dut->id)
        ->and($own->refresh()->title_fr)->not->toBe('A');

    expect(app(SaveServiceSteps::class)->handle($this->bsc, $this->editor, []))->toBeTrue()
        ->and($this->bsc->steps()->count())->toBe(0);
});

test('les pièces contrôlées à la soumission gardent leur type et restent obligatoires', function () {
    $bill = ServiceRequirement::factory()->create(['service_id' => $this->bsc->id, 'label_fr' => 'Connaissement', 'document_kind' => BscDocumentKind::BillOfLading->value]);
    $invoice = ServiceRequirement::factory()->create(['service_id' => $this->bsc->id, 'label_fr' => 'Facture commerciale', 'document_kind' => BscDocumentKind::CommercialInvoice->value]);
    $other = ServiceRequirement::factory()->create(['service_id' => $this->bsc->id, 'label_fr' => '[Autres pièces à confirmer par l’OIC]']);

    $changed = app(SaveServiceRequirements::class)->handle($this->bsc, $this->editor, [
        ['uuid' => $bill->uuid, 'label_fr' => 'Connaissement (B/L)', 'label_en' => 'Bill of lading', 'document_kind' => 'other', 'is_mandatory' => true],
        ['uuid' => $invoice->uuid, 'label_fr' => 'Facture commerciale'],
        ['label_fr' => 'Liste de colisage [à confirmer]', 'is_mandatory' => false, 'document_kind' => BscDocumentKind::Other->value],
    ]);

    $added = $this->bsc->requirements()->get()->last();
    expect($changed)->toBeTrue()
        ->and($bill->refresh())->label_fr->toBe('Connaissement (B/L)')->label_en->toBe('Bill of lading')
        ->document_kind->toBe('bill_of_lading')->is_mandatory->toBeTrue()
        ->and($invoice->refresh()->document_kind)->toBe('commercial_invoice')
        ->and($added)->label_fr->toBe('Liste de colisage [à confirmer]')->document_kind->toBeNull()->is_mandatory->toBeFalse()
        ->and(ServiceRequirement::query()->whereKey($other->id)->exists())->toBeFalse()
        ->and(app(RequiredDocuments::class)->kinds())->toBe([BscDocumentKind::BillOfLading, BscDocumentKind::CommercialInvoice])
        ->and(catalogLog('service.requirements_updated'))->toMatchArray(['added' => 1, 'updated' => 1, 'removed' => 1]);

    $save = fn (array $requirements) => catalogRefusal(fn () => app(SaveServiceRequirements::class)->handle($this->bsc, $this->editor, $requirements));
    expect($save([['uuid' => $bill->uuid, 'label_fr' => 'Connaissement']]))->toBe('service.requirement_locked')
        ->and($save([
            ['uuid' => $bill->uuid, 'label_fr' => 'Connaissement', 'is_mandatory' => false],
            ['uuid' => $invoice->uuid, 'label_fr' => 'Facture commerciale'],
            ['uuid' => $added->uuid, 'label_fr' => 'Liste de colisage [à confirmer]'],
        ]))->toBe('service.requirement_locked')
        ->and($bill->refresh())->label_fr->toBe('Connaissement (B/L)')->is_mandatory->toBeTrue()
        ->and(ServiceRequirement::query()->whereKey($invoice->id)->exists())->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'service.requirements_updated')->count())->toBe(1);
});

test('les pièces à fournir sont contrôlées', function () {
    $save = fn (array $requirements) => catalogErrors(fn () => app(SaveServiceRequirements::class)->handle($this->bsc, $this->editor, $requirements));

    expect($save([['label_fr' => '']]))->toBe(['requirements.0.label_fr'])
        ->and($save([['label_fr' => 'Pièce', 'is_mandatory' => 'oui']]))->toBe(['requirements.0.is_mandatory'])
        ->and($save([['uuid' => ServiceRequirement::factory()->create(['service_id' => $this->dut->id])->uuid, 'label_fr' => 'Pièce']]))->toBe(['requirements.0.uuid'])
        ->and(catalogErrors(fn () => app(SaveServiceRequirements::class)->handle($this->bsc, $this->editor, 'texte')))->toBe(['requirements']);
});

test('créer, modifier, ordonner et retirer des questions, par fiche ou générales', function () {
    $existing = Faq::factory()->create(['service_id' => $this->bsc->id, 'position' => 1]);
    $general = Faq::factory()->create(['service_id' => null, 'position' => 1]);

    $faq = app(SaveFaq::class)->handle(null, $this->editor, ['question_fr' => 'Combien coûte un BSC ?', 'answer_fr' => '[à fournir]', 'is_published' => true, 'position' => 9], $this->bsc);
    expect($faq)->service_id->toBe($this->bsc->id)->position->toBe(2)->is_published->toBeFalse()->uuid->not->toBeNull()
        ->and(catalogLog('faq.saved'))->toBe(['created' => true, 'fields' => ['question_fr', 'answer_fr']]);

    $second = app(SaveFaq::class)->handle(null, $this->editor, ['question_fr' => 'Qui contacter ?', 'answer_fr' => 'L’OIC.']);
    expect($second)->service_id->toBeNull()->position->toBe(2);

    app(SaveFaq::class)->handle($faq, $this->editor, ['question_fr' => 'Combien coûte un BSC ?', 'answer_en' => '[to be provided]', 'answer_fr' => '[à fournir]'], $this->dut);
    expect($faq->refresh())->service_id->toBe($this->bsc->id)->answer_en->toBe('[to be provided]')
        ->and(catalogLog('faq.saved'))->toBe(['created' => false, 'fields' => ['answer_en']])
        ->and(catalogErrors(fn () => app(SaveFaq::class)->handle($faq, $this->editor, ['question_fr' => '', 'answer_fr' => ''])))->toBe(['question_fr', 'answer_fr']);

    expect(app(ReorderFaqs::class)->handle($this->bsc, $this->editor, [$faq->uuid, $existing->uuid]))->toBeTrue()
        ->and($this->bsc->faqs()->pluck('uuid')->all())->toBe([$faq->uuid, $existing->uuid])
        ->and(catalogLog('faqs.reordered'))->toBe(['service' => 'bsc', 'before' => [$existing->uuid, $faq->uuid], 'after' => [$faq->uuid, $existing->uuid]])
        ->and(catalogErrors(fn () => app(ReorderFaqs::class)->handle($this->bsc, $this->editor, [$faq->uuid, $general->uuid])))->toBe(['uuids'])
        ->and(app(ReorderFaqs::class)->handle(null, $this->editor, [$second->uuid, $general->uuid]))->toBeTrue()
        ->and(Faq::query()->whereNull('service_id')->orderBy('position')->pluck('uuid')->all())->toBe([$second->uuid, $general->uuid]);

    app(DeleteFaq::class)->handle($faq, $this->editor);
    expect($faq->refresh()->trashed())->toBeTrue()
        ->and($existing->refresh()->position)->toBe(1)
        ->and(catalogLog('faq.deleted'))->toBe(['service' => 'bsc']);
});

test('une question ne se publie que complète en français', function () {
    $faq = Faq::factory()->create(['service_id' => $this->bsc->id, 'question_fr' => 'Combien coûte un BSC ?', 'answer_fr' => '[à fournir]', 'answer_en' => 'It is free.', 'is_published' => false]);

    expect(catalogRefusal(fn () => app(PublishFaq::class)->handle($faq, $this->editor)))->toBe('faq.not_answered')
        ->and($faq->refresh()->is_published)->toBeFalse();

    app()->setLocale('en');
    expect(catalogRefusal(fn () => app(PublishFaq::class)->handle($faq, $this->editor)))->toBe('faq.not_answered');
    app()->setLocale('fr');

    $faq->forceFill(['answer_fr' => 'Les frais sont fixés par l’OIC.'])->save();
    expect(app(PublishFaq::class)->handle($faq, $this->editor))->toBeTrue()
        ->and($faq->refresh()->is_published)->toBeTrue()
        ->and(catalogLog('faq.published'))->toBe(['from' => 'unpublished', 'to' => 'published'])
        ->and(app(PublishFaq::class)->handle($faq, $this->editor))->toBeFalse()
        ->and(app(UnpublishFaq::class)->handle($faq, $this->editor))->toBeTrue()
        ->and($faq->refresh()->is_published)->toBeFalse()
        ->and(catalogLog('faq.unpublished'))->toBe(['from' => 'published', 'to' => 'unpublished']);
});

test('rattacher un document existant à une fiche, puis l’en détacher', function () {
    $document = Document::factory()->create(['service_id' => null, 'path' => 'documents/guide.pdf']);
    $elsewhere = Document::factory()->create(['service_id' => $this->dut->id]);

    expect(app(LinkServiceDocument::class)->handle($this->bsc, $document, $this->editor))->toBeTrue()
        ->and($document->refresh())->service_id->toBe($this->bsc->id)->path->toBe('documents/guide.pdf')->is_published->toBeTrue()
        ->and(catalogLog('service.document_linked'))->toBe(['document' => $document->uuid])
        ->and(app(LinkServiceDocument::class)->handle($this->bsc, $document, $this->editor))->toBeFalse()
        ->and(catalogRefusal(fn () => app(LinkServiceDocument::class)->handle($this->bsc, $elsewhere, $this->editor)))->toBe('service.document_elsewhere')
        ->and($elsewhere->refresh()->service_id)->toBe($this->dut->id)
        ->and(app(UnlinkServiceDocument::class)->handle($this->bsc, $elsewhere, $this->editor))->toBeFalse()
        ->and($elsewhere->refresh()->service_id)->toBe($this->dut->id)
        ->and(app(UnlinkServiceDocument::class)->handle($this->bsc, $document, $this->editor))->toBeTrue()
        ->and($document->refresh()->service_id)->toBeNull()
        ->and(catalogLog('service.document_unlinked'))->toBe(['document' => $document->uuid]);
});

<?php

use App\Actions\Bsc\DuplicateBscRequest;
use App\Actions\Bsc\SubmitBscRequest;
use App\Actions\Bsc\UpdateBscDraft;
use App\Actions\Payment\StartPayment;
use App\Enums\BscDocumentKind;
use App\Enums\BscFeeDecision;
use App\Enums\BscStatus;
use App\Enums\GuceStatus;
use App\Enums\OrganizationRole;
use App\Enums\PaymentStatus;
use App\Enums\ReviewStatus;
use App\Enums\StaffRole;
use App\Jobs\Bsc\GenerateBscPdfJob;
use App\Jobs\Bsc\TransmitBscToGuceJob;
use App\Models\ActivityLog;
use App\Models\BscDocument;
use App\Models\BscRequest;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Bsc\BscAmountCorrected;
use App\Notifications\Bsc\BscStatusUpdated;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Notification::fake();
    Storage::fake('private');
    $this->seed(CatalogSeeder::class); // pièces exigées de la fiche BSC
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Structure Exemple']);
    $this->member = User::factory()->inOrganization($this->organization, OrganizationRole::Owner)->create();
});

function bscOfficer(string $name = 'Agent Exemple'): User
{
    $officer = confirmedAgent(StaffRole::BscOfficer);
    $officer->update(['name' => $name]);
    test()->actingAs($officer);

    return $officer;
}

/** BSC de la structure du test, envoyé à l'OIC. */
function sentBsc(BscStatus $status, array $data = [], ReviewStatus $documents = ReviewStatus::Accepted): BscRequest
{
    return bscAt($status, test()->organization, ['submitted_at' => now()->subDay(), ...$data], $documents);
}

function bscPage(BscRequest $bsc): string
{
    return route('admin.bsc.show', $bsc);
}

/** @return array<string, array{string, array<string, mixed>}> */
function bscWrites(BscRequest $bsc, ?BscDocument $document = null): array
{
    $piece = ['bsc' => $bsc->uuid, 'document' => ($document ?? $bsc->documents->first())->uuid];

    return [
        'prendre en charge' => [route('admin.bsc.take', $bsc), []],
        'confier' => [route('admin.bsc.assign', $bsc), ['agent' => User::query()->where('type', 'staff')->value('uuid')]],
        'demander un complément' => [route('admin.bsc.complement', $bsc), ['reason' => 'Motif']],
        'refuser' => [route('admin.bsc.reject', $bsc), ['reason' => 'Motif']],
        'valider' => [route('admin.bsc.validate', $bsc), ['fee_decision' => 'waived']],
        'corriger le montant' => [route('admin.bsc.fees', $bsc), ['fee_decision' => 'waived', 'current_amount_xof' => (string) $bsc->amount_xof, 'reason' => 'Motif']],
        'relancer le PDF' => [route('admin.bsc.pdf.retry', $bsc), []],
        'relancer le GUCE' => [route('admin.bsc.guce.resend', $bsc), []],
        'accepter une pièce' => [route('admin.bsc.documents.accept', $piece), []],
        'refuser une pièce' => [route('admin.bsc.documents.reject', $piece), ['reason' => 'Motif']],
    ];
}

/** @return list<string> références de la file, dans l'ordre de la page */
function bscQueue(string $query = ''): array
{
    preg_match_all('/<th scope="row".*?>\s*(BSC-[\w-]+)\s*<\/a>/s', test()->get('/admin/bsc'.$query)->assertOk()->getContent(), $matches);

    return $matches[1];
}

test('seul un instructeur BSC ouvre le module et décide', function (?StaffRole $role) {
    $bsc = sentBsc(BscStatus::InReview);
    $this->actingAs($role ? confirmedAgent($role) : $this->member);

    foreach ([route('admin.bsc.index'), bscPage($bsc), route('admin.bsc.document', $bsc)] as $url) {
        $this->get($url)->assertForbidden();
    }
    foreach (bscWrites($bsc) as [$url, $data]) {
        $this->post($url, $data)->assertForbidden();
    }
    expect($bsc->fresh()->status)->toBe(BscStatus::InReview);
})->with([...collect(StaffRole::cases())->reject(fn ($role) => in_array($role, [StaffRole::SuperAdmin, StaffRole::BscOfficer], true))->mapWithKeys(fn ($role) => [$role->value => [$role]])->all(), 'chargeur' => [null]]);

test('la file montre d’abord les dossiers à instruire, les plus anciens en tête', function () {
    sentBsc(BscStatus::Validated, ['reference' => 'BSC-ANCIEN-VALIDE', 'submitted_at' => now()->subYear()]);
    sentBsc(BscStatus::Submitted, ['reference' => 'BSC-RECENT', 'submitted_at' => now()->subDay()]);
    sentBsc(BscStatus::InReview, ['reference' => 'BSC-ANCIEN', 'submitted_at' => now()->subDays(5), 'created_at' => now()]);
    sentBsc(BscStatus::AwaitingPayment, ['reference' => 'BSC-PAIEMENT', 'submitted_at' => now()->subDays(9)]);
    bscOfficer();

    expect(bscQueue())->toBe(['BSC-ANCIEN', 'BSC-RECENT', 'BSC-ANCIEN-VALIDE', 'BSC-PAIEMENT'])
        ->and(bscQueue('?tri=reference&sens=desc'))->toBe(['BSC-RECENT', 'BSC-PAIEMENT', 'BSC-ANCIEN-VALIDE', 'BSC-ANCIEN'])
        ->and(bscQueue('?statut=awaiting_payment'))->toBe(['BSC-PAIEMENT'])
        ->and(bscQueue('?statut=inconnu&tri=mot&q[]=x&agent[]=y'))->toHaveCount(4);
    $this->get('/admin')->assertSeeHtml('data-queue="bsc">2<')->assertSeeHtml('href="'.route('admin.bsc.index').'"');
    $this->get('/admin/bsc?q=introuvable')->assertSee('Aucune demande de BSC ne correspond');
});

test('un brouillon est introuvable, même annulé avant son envoi', function (BscStatus $status) {
    $bsc = sentBsc($status, ['submitted_at' => null]);
    bscOfficer();

    expect(bscQueue())->toBe([])->and(bscQueue('?statut='.$status->value))->toBe([]);
    foreach ([bscPage($bsc), route('admin.bsc.document', $bsc)] as $url) {
        $this->get($url)->assertNotFound();
    }
    foreach (bscWrites($bsc) as [$url, $data]) {
        $this->post($url, $data)->assertNotFound();
    }
    $this->get('/admin/recherche?q='.$bsc->reference)->assertSee('Aucun dossier trouvé');
})->with([BscStatus::Draft, BscStatus::Cancelled]);

test('un dossier annulé après son envoi reste consultable', function () {
    $bsc = sentBsc(BscStatus::Cancelled);
    bscOfficer();

    $this->get(bscPage($bsc))->assertOk()->assertSee('Le chargeur a annulé cette demande.');
});

test('la recherche porte sur la référence, la structure et le connaissement', function (string $term, array $expected) {
    sentBsc(BscStatus::Submitted, ['reference' => 'BSC-UN', 'bill_of_lading' => 'BL_111']);
    bscAt(BscStatus::Submitted, Organization::factory()->create(['legal_name' => 'Autre Négoce']), ['reference' => 'BSC-DEUX', 'bill_of_lading' => 'BLX222']);
    bscOfficer();

    expect(bscQueue('?q='.urlencode($term)))->toBe($expected);
})->with([
    'référence' => ['bsc-un', ['BSC-UN']],
    'structure' => ['négoce', ['BSC-DEUX']],
    'connaissement' => ['BLX2', ['BSC-DEUX']],
    'caractère spécial' => ['BL_', ['BSC-UN']],
]);

test('la file se filtre par agent, et les onglets comptent ce filtre', function () {
    $former = User::factory()->staff(StaffRole::BscOfficer)->create(['name' => 'Ancien Instructeur', 'is_active' => false]);
    $me = bscOfficer();
    sentBsc(BscStatus::InReview, ['reference' => 'BSC-MOI', 'assigned_to' => $me->id]);
    sentBsc(BscStatus::InReview, ['reference' => 'BSC-ANCIEN', 'assigned_to' => $former->id]);
    sentBsc(BscStatus::Submitted, ['reference' => 'BSC-LIBRE']);

    expect(bscQueue('?agent=moi'))->toBe(['BSC-MOI'])
        ->and(bscQueue('?agent=aucun'))->toBe(['BSC-LIBRE'])
        ->and(bscQueue('?agent='.$former->uuid))->toBe(['BSC-ANCIEN'])
        ->and(bscQueue('?agent=x'))->toBe([]);
    $this->get('/admin/bsc?agent=moi')->assertViewHas('counts', ['in_review' => 1])->assertSee('Ancien Instructeur (compte désactivé)');
});

test('« Dossier suivant » passe les dossiers confiés à un collègue', function () {
    $colleague = bscOfficer('Collègue');
    bscOfficer();
    $first = sentBsc(BscStatus::Submitted, ['submitted_at' => now()->subDays(4)]);
    sentBsc(BscStatus::InReview, ['submitted_at' => now()->subDays(3), 'assigned_to' => $colleague->id]);
    $last = sentBsc(BscStatus::Submitted, ['submitted_at' => now()->subDays(2)]);

    $this->get(bscPage($first))->assertViewHas('next', bscPage($last));
    $this->get(bscPage($last))->assertViewHas('next', null);
});

test('le tableau de bord compte et liste les BSC confiés à l’agent', function () {
    $colleague = bscOfficer('Collègue');
    $me = bscOfficer();
    $mine = sentBsc(BscStatus::AwaitingPayment, ['assigned_to' => $me->id]);
    $closed = sentBsc(BscStatus::Validated, ['assigned_to' => $me->id]);
    $other = sentBsc(BscStatus::InReview, ['assigned_to' => $colleague->id]);

    $this->get('/admin')->assertSee('Mes dossiers assignés (1)')->assertSeeHtml('href="'.bscPage($mine).'"')
        ->assertDontSee([$closed->reference, $other->reference]);
});

test('la fiche montre la demande, la structure, les pièces et les frais', function () {
    $bsc = sentBsc(BscStatus::InReview);
    $officer = bscOfficer();

    $this->get(bscPage($bsc))->assertOk()
        ->assertSee(['Navire de test', 'TEST-001', 'BEANR', '08/01/2027', '8708.99', 'MSCU 482193-0, MSCU 482207-4', "38\u{202F}400 kg", "96\u{202F}500 EUR", 'Structure Exemple', 'bill_of_lading.pdf', 'Pas encore décidés'])
        ->assertDontSeeHtml(route('admin.organizations.show', $this->organization));
    $officer->staffRoles()->create(['role' => StaffRole::AccountOfficer]);
    $this->actingAs($officer->fresh())->get(bscPage($bsc))->assertSeeHtml('href="'.route('admin.organizations.show', $this->organization).'"');
});

test('un dossier est pris en charge, puis confié à un collègue', function () {
    $colleague = bscOfficer('Collègue Exemple');
    $me = bscOfficer();
    $bsc = sentBsc(BscStatus::Submitted);

    $this->post(route('admin.bsc.take', $bsc))->assertRedirect(bscPage($bsc))->assertSessionHas('success');
    expect($bsc->fresh())->status->toBe(BscStatus::InReview)->assigned_to->toBe($me->id);

    $this->get(bscPage($bsc))->assertSeeHtml('value="'.$colleague->uuid.'"')->assertDontSeeHtml('value="'.$me->uuid.'"');
    $this->post(route('admin.bsc.assign', $bsc), ['agent' => $colleague->uuid])->assertSessionHas('success');
    expect($bsc->fresh()->assigned_to)->toBe($colleague->id);

    // Signalé, sans empêcher de décider.
    $this->get(bscPage($bsc))->assertSee(['Dossier confié à Collègue Exemple', 'Agent : Collègue Exemple'])->assertSeeHtml('data-dialog-open="action-validate"');
    $this->post(...bscWrites($bsc)['valider'])->assertSessionHas('success');
    expect($bsc->fresh()->status)->toBe(BscStatus::Validated);
});

test('un dossier ne se confie qu’à un instructeur actif', function (Closure $agent) {
    $bsc = sentBsc(BscStatus::InReview);
    bscOfficer();

    $this->from(bscPage($bsc))->post(route('admin.bsc.assign', $bsc), ['agent' => $agent(), '_action' => 'assign'])->assertRedirect(bscPage($bsc));
    expect($bsc->fresh()->assigned_to)->toBeNull()
        ->and($this->get(bscPage($bsc))->assertSee('Choisissez un instructeur BSC actif.')->getContent())->toMatch('/<dialog id="action-assign"[^>]*data-dialog-auto/');
})->with([
    'autre rôle' => [fn () => confirmedAgent(StaffRole::Finance)->uuid],
    'désactivé' => [fn () => User::factory()->staff(StaffRole::BscOfficer)->create(['is_active' => false])->uuid],
    'absent' => [fn () => null],
    'illisible' => [fn () => ['x']],
]);

test('une pièce est acceptée, puis refusée avec un motif visible du chargeur', function () {
    $bsc = sentBsc(BscStatus::InReview, documents: ReviewStatus::Pending);
    $document = $bsc->documents->first();
    $officer = bscOfficer();
    $writes = bscWrites($bsc);

    $this->post(...$writes['accepter une pièce'])->assertRedirect(bscPage($bsc))->assertSessionHas('success');
    expect($document->fresh())->status->toBe(ReviewStatus::Accepted)->reviewed_by->toBe($officer->id);

    $this->from(bscPage($bsc))->post($writes['refuser une pièce'][0], ['reason' => ' ', '_action' => "reject-{$document->uuid}"])->assertRedirect(bscPage($bsc));
    expect($document->fresh()->status)->toBe(ReviewStatus::Accepted);
    $this->get(bscPage($bsc))->assertSeeHtml('id="action-reject-'.$document->uuid.'-error"')->assertSee('Aucun message ne leur est envoyé');

    $this->post($writes['refuser une pièce'][0], ['reason' => 'Document illisible'])->assertSessionHas('success');
    expect($document->fresh())->status->toBe(ReviewStatus::Rejected)->comment->toBe('Document illisible');
    Notification::assertNothingSent(); // ce que l'écran annonce
    $this->get(bscPage($bsc))->assertSee(['Commentaire : Document illisible', 'Pièce refusée', 'Pièce : Connaissement']);
});

test('une pièce d’un autre dossier est introuvable, une pièce retirée est signalée', function () {
    $bsc = sentBsc(BscStatus::InReview);
    $foreign = sentBsc(BscStatus::InReview, documents: ReviewStatus::Pending)->documents->first();
    $removed = BscDocument::factory()->for($bsc)->create();
    $removed->delete();
    bscOfficer();

    foreach (['accepter une pièce', 'refuser une pièce'] as $write) {
        $this->post(...bscWrites($bsc, $foreign)[$write])->assertNotFound();
        $this->post(...bscWrites($bsc, $removed)[$write])->assertSessionHas('error', fn ($text) => str_contains($text, 'retiré'));
    }
    expect($foreign->fresh()->status)->toBe(ReviewStatus::Pending);
});

test('la fiche dit pourquoi la validation est bloquée, et l’action la refuse', function (ReviewStatus $first, string $reason) {
    $bsc = sentBsc(BscStatus::InReview);
    $bsc->documents->first()->forceFill(['status' => $first])->save();
    bscOfficer();

    $this->get(bscPage($bsc))->assertSee($reason)->assertDontSeeHtml('data-dialog-open="action-validate"')->assertSeeHtml('data-dialog-open="action-complement"');
    $this->post(...bscWrites($bsc)['valider'])->assertSessionHas('error', __('domain.bsc_documents_not_reviewed'));
    expect($bsc->fresh()->status)->toBe(BscStatus::InReview);
})->with([
    'à contrôler' => [ReviewStatus::Pending, "1\u{A0}pièce reste à contrôler."],
    'refusée' => [ReviewStatus::Rejected, 'Pièce exigée refusée ou absente : Connaissement (Bill of Lading).'],
]);

test('une autre pièce refusée ne bloque pas la validation', function () {
    $bsc = sentBsc(BscStatus::InReview);
    BscDocument::factory()->for($bsc)->create(['kind' => BscDocumentKind::Other])->forceFill(['status' => ReviewStatus::Rejected])->save();
    bscOfficer();

    $this->get(bscPage($bsc))->assertDontSee('Validation impossible')->assertSeeHtml('data-dialog-open="action-validate"');
    $this->post(...bscWrites($bsc)['valider'])->assertSessionHas('success');
});

test('une demande est validée avec un montant', function () {
    $bsc = sentBsc(BscStatus::InReview);
    $officer = bscOfficer();

    $html = $this->get(bscPage($bsc))->getContent();
    expect($html)->not->toMatch('/name="fee_decision"[^>]*\schecked/')->toMatch('/name="amount_xof"[^>]*value=""/');

    $this->post(route('admin.bsc.validate', $bsc), ['fee_decision' => 'charged', 'amount_xof' => "25\u{202F}000"])
        ->assertRedirect(bscPage($bsc))->assertSessionHas('success', fn ($text) => str_contains($text, "25\u{A0}000\u{A0}FCFA à payer"));
    expect($bsc->fresh())->status->toBe(BscStatus::AwaitingPayment)->amount_xof->toBe(25000)->fee_decided_by->toBe($officer->id);
    Notification::assertSentTo($this->member, BscStatusUpdated::class, fn ($notification) => $notification->status === BscStatus::AwaitingPayment);
    $this->get('/admin')->assertDontSeeHtml('data-queue="bsc"'); // badge à jour sans attendre le cache
});

test('une demande validée sans frais donne accès au document', function () {
    $bsc = sentBsc(BscStatus::InReview);
    bscOfficer();

    $this->post(...bscWrites($bsc)['valider'])->assertSessionHas('success', fn ($text) => str_contains($text, 'validé, sans frais'));
    expect($bsc->fresh())->status->toBe(BscStatus::Validated)->fee_decision->toBe(BscFeeDecision::Waived)->amount_xof->toBeNull();
    $this->get(bscPage($bsc))->assertSee(['Sans frais', 'Transmission simulée (rien n’a été envoyé)'])->assertSeeHtml('href="'.route('admin.bsc.document', $bsc).'"');
    $this->get(route('admin.bsc.document', $bsc))->assertOk()->assertDownload($bsc->reference.'.pdf');
});

test('une décision de frais absente ou inexacte est refusée', function (array $data, string $message) {
    $bsc = sentBsc(BscStatus::InReview);
    bscOfficer();

    $this->from(bscPage($bsc))->post(route('admin.bsc.validate', $bsc), [...$data, '_action' => 'validate'])->assertRedirect(bscPage($bsc));
    expect($bsc->fresh())->status->toBe(BscStatus::InReview)->fee_decision->toBeNull()
        ->and($this->get(bscPage($bsc))->assertSee($message)->getContent())->toMatch('/<dialog id="action-validate"[^>]*data-dialog-auto/');
})->with([
    'aucun choix' => [[], 'Choisissez un montant à payer, ou « sans frais ».'],
    'montant sans choix' => [['amount_xof' => '25000'], 'Choisissez un montant à payer, ou « sans frais ».'],
    'choix sans montant' => [['fee_decision' => 'charged', 'amount_xof' => ''], 'Saisissez le montant à payer.'],
    'zéro' => [['fee_decision' => 'charged', 'amount_xof' => '0'], 'Saisissez un montant supérieur à zéro'],
    'décimales' => [['fee_decision' => 'charged', 'amount_xof' => '25.000'], 'Saisissez un montant entier en francs CFA'],
    'sans frais avec montant' => [['fee_decision' => 'waived', 'amount_xof' => '25000'], 'Ne saisissez aucun montant avec « sans frais ».'],
]);

test('un complément et un refus exigent un motif, transmis aux membres', function (string $write, string $key, BscStatus $to) {
    $bsc = sentBsc(BscStatus::InReview);
    bscOfficer();
    [$url] = bscWrites($bsc)[$write];

    $this->from(bscPage($bsc))->post($url, ['reason' => '', '_action' => $key])->assertRedirect(bscPage($bsc));
    expect($bsc->fresh()->status)->toBe(BscStatus::InReview);
    $this->get(bscPage($bsc))->assertSeeHtml('id="action-'.$key.'-error"')->assertSee('à tous les membres actifs de la structure');

    $this->post($url, ['reason' => 'Motif précis'])->assertRedirect(bscPage($bsc))->assertSessionHas('success');
    expect($bsc->fresh()->status)->toBe($to);
    Notification::assertSentTo($this->member, BscStatusUpdated::class, fn ($notification) => $notification->reason === 'Motif précis');
    $this->get(bscPage($bsc))->assertSee('Motif : Motif précis')->assertDontSeeHtml('data-dialog-open="action-'.$key.'"');
})->with([
    ['demander un complément', 'complement', BscStatus::Incomplete],
    ['refuser', 'reject', BscStatus::Rejected],
]);

test('un dossier complété montre le complément demandé et les champs modifiés', function () {
    $bsc = sentBsc(BscStatus::InReview);
    $bsc->documents->each(fn ($document) => $document->forceFill(['reviewed_at' => now()->subHour()])->save());
    bscOfficer();
    $this->post(route('admin.bsc.complement', $bsc), ['reason' => 'Vérifiez le poids']);
    app(UpdateBscDraft::class)->handle($bsc->fresh(), $this->member, ['gross_weight_kg' => 40000]);
    app(SubmitBscRequest::class)->handle($bsc->fresh(), $this->member);

    $html = $this->get(bscPage($bsc))->assertSee(['Complément demandé : Vérifiez le poids', 'Informations modifiées : poids brut.', 'avant la modification des informations : à relire'])->getContent();
    expect(substr_count($html, '>Modifié</span>'))->toBe(1);
});

describe('correction du montant', function () {
    beforeEach(function () {
        $this->bsc = sentBsc(BscStatus::AwaitingPayment, ['fee_decision' => 'charged', 'amount_xof' => 25000]);
        $this->officer = bscOfficer();
        $this->correct = fn (array $data) => $this->from(bscPage($this->bsc))->post(route('admin.bsc.fees', $this->bsc), ['_action' => 'correct-fees', ...$data]);
    });

    test('un autre montant remplace l’ancien et annule le paiement en attente', function () {
        $payment = app(StartPayment::class)->handle($this->bsc, $this->member, (string) Str::uuid());
        $html = $this->get(bscPage($this->bsc))->assertSee(["Montant actuel : 25\u{A0}000\u{A0}FCFA", 'interne, non montré au chargeur'])->getContent();
        expect($html)->toContain('name="current_amount_xof" value="25000"')->toMatch('/name="amount_xof"[^>]*value=""/');

        ($this->correct)(['fee_decision' => 'charged', 'amount_xof' => '30 000', 'current_amount_xof' => '25000', 'reason' => 'Erreur de saisie'])->assertSessionHas('success');
        expect($this->bsc->fresh())->status->toBe(BscStatus::AwaitingPayment)->amount_xof->toBe(30000)
            ->and($payment->fresh()->status)->toBe(PaymentStatus::Cancelled)
            ->and($this->bsc->statusHistories()->whereNotNull('comment')->exists())->toBeFalse();
        Notification::assertSentTo($this->member, BscAmountCorrected::class);
        $this->get(bscPage($this->bsc))->assertSee(["Ancien montant : 25\u{A0}000\u{A0}FCFA", "Nouveaux frais : 30\u{A0}000\u{A0}FCFA", 'Motif interne : Erreur de saisie']);
    });

    test('« sans frais » valide le BSC', function () {
        ($this->correct)(['fee_decision' => 'waived', 'current_amount_xof' => '25000', 'reason' => 'Exonération'])->assertSessionHas('success');
        expect($this->bsc->fresh())->status->toBe(BscStatus::Validated)->amount_xof->toBeNull();
    });

    test('un montant affiché périmé, absent ou illisible est refusé', function (array $shown) {
        ($this->correct)(['fee_decision' => 'charged', 'amount_xof' => '30000', 'reason' => 'Motif', ...$shown])
            ->assertRedirect(bscPage($this->bsc))->assertSessionHas('error', __('domain.bsc_fee_outdated'));
        expect($this->bsc->fresh()->amount_xof)->toBe(25000);
        Notification::assertNothingSent();
    })->with([
        'périmé' => [['current_amount_xof' => '20000']],
        'absent' => [[]],
        'vide' => [['current_amount_xof' => '']],
        'illisible' => [['current_amount_xof' => ['25000']]],
    ]);

    test('un motif, un choix et un montant différent sont exigés', function (array $data, string $message) {
        ($this->correct)(['current_amount_xof' => '25000', ...$data])->assertRedirect(bscPage($this->bsc));
        expect($this->bsc->fresh()->amount_xof)->toBe(25000)
            ->and($this->get(bscPage($this->bsc))->assertSee($message)->getContent())->toMatch('/<dialog id="action-correct-fees"[^>]*data-dialog-auto/');
    })->with([
        'sans motif' => [['fee_decision' => 'charged', 'amount_xof' => '30000', 'reason' => ''], 'Le champ motif est obligatoire.'],
        'sans choix' => [['reason' => 'Motif'], 'Choisissez un montant à payer, ou « sans frais ».'],
        'même montant' => [['fee_decision' => 'charged', 'amount_xof' => '25000', 'reason' => 'Motif'], 'C’est déjà le montant à payer.'],
    ]);
});

test('une décision impossible dans le statut actuel est refusée avec un message', function (BscStatus $status, string $write) {
    $bsc = sentBsc($status, ['amount_xof' => 25000]);
    bscOfficer();

    $this->post(...bscWrites($bsc)[$write])->assertRedirect(bscPage($bsc))->assertSessionHas('error');
    expect($bsc->fresh()->status)->toBe($status)->and(ActivityLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    [BscStatus::InReview, 'prendre en charge'],
    [BscStatus::Submitted, 'valider'],
    [BscStatus::AwaitingPayment, 'valider'],
    [BscStatus::Submitted, 'demander un complément'],
    [BscStatus::AwaitingPayment, 'refuser'],
    [BscStatus::InReview, 'corriger le montant'],
    [BscStatus::Validated, 'confier'],
    [BscStatus::Submitted, 'refuser une pièce'],
    [BscStatus::InReview, 'relancer le PDF'],
    [BscStatus::Validated, 'relancer le GUCE'],
]);

test('le PDF et la transmission au GUCE en échec se relancent', function () {
    Queue::fake();
    $bsc = sentBsc(BscStatus::Validated, ['fee_decision' => 'waived', 'guce_status' => GuceStatus::Failed, 'pdf_path' => 'bsc/disparu.pdf']);
    $bsc->logActivity('bsc_request.pdf_failed');
    bscOfficer();

    $this->get(bscPage($bsc))->assertSee(['Transmission en échec', 'Le chargeur ne voit pas cet échec', 'La préparation a échoué.', 'Relancer la préparation du PDF', 'Relancer la transmission au GUCE'])
        ->assertDontSeeHtml('href="'.route('admin.bsc.document', $bsc).'"');
    $this->get(route('admin.bsc.document', $bsc))->assertNotFound();

    $this->post(...bscWrites($bsc)['relancer le PDF'])->assertSessionHas('success');
    $this->post(...bscWrites($bsc)['relancer le GUCE'])->assertSessionHas('success');
    Queue::assertPushed(GenerateBscPdfJob::class);
    Queue::assertPushed(TransmitBscToGuceJob::class);
    expect($bsc->fresh()->guce_status)->toBe(GuceStatus::Pending);
    $this->get(bscPage($bsc))->assertSee('Transmission en cours')->assertDontSee('Relancer la transmission au GUCE');
});

test('une demande refusée et sa nouvelle demande se renvoient l’une à l’autre, brouillon exclu', function () {
    $rejected = sentBsc(BscStatus::Rejected);
    $copy = app(DuplicateBscRequest::class)->handle($rejected, $this->member, (string) Str::uuid());
    bscOfficer();

    $this->get(bscPage($rejected))->assertDontSee($copy->reference);

    $copy->forceFill(['status' => BscStatus::Submitted, 'submitted_at' => now()])->save();
    $this->get(bscPage($rejected))->assertSeeHtml('href="'.bscPage($copy).'"');
    $this->get(bscPage($copy))->assertSee('à partir du dossier refusé')->assertSeeHtml('href="'.bscPage($rejected).'"');
});

test('le journal tait la préparation du brouillon et les données inconnues', function () {
    $bsc = sentBsc(BscStatus::Submitted, ['submitted_at' => now()->subHour()]);
    $this->travel(-1)->days();
    $bsc->logActivity('bsc_request.updated', ['fields' => ['vessel_name']], $this->member);
    $this->travelBack();
    $bsc->logActivity('bsc_request.updated', ['fields' => ['hs_code', 'champ_secret']], $this->member);
    bscOfficer();

    $this->get(bscPage($bsc))->assertSee('Champs modifiés : code SH')->assertDontSee(['Champs modifiés : navire', 'champ_secret']);
});

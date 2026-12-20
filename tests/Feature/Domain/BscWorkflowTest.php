<?php

use App\Actions\Bsc\AddBscDocument;
use App\Actions\Bsc\AssignBscRequest;
use App\Actions\Bsc\CancelBscRequest;
use App\Actions\Bsc\CompleteBscPayment;
use App\Actions\Bsc\CreateBscDraft;
use App\Actions\Bsc\GenerateBscPdf;
use App\Actions\Bsc\RejectBscRequest;
use App\Actions\Bsc\RemoveBscDocument;
use App\Actions\Bsc\RequestBscComplement;
use App\Actions\Bsc\ResendBscToGuce;
use App\Actions\Bsc\RetryBscPdf;
use App\Actions\Bsc\ReviewBscDocument;
use App\Actions\Bsc\SubmitBscRequest;
use App\Actions\Bsc\TakeBscRequest;
use App\Actions\Bsc\UpdateBscDraft;
use App\Actions\Bsc\ValidateBscRequest;
use App\Actions\Payment\RecordPaymentEvent;
use App\Actions\Payment\StartPayment;
use App\Enums\BscDocumentKind;
use App\Enums\BscFeeDecision;
use App\Enums\BscStatus;
use App\Enums\GuceStatus;
use App\Enums\OrganizationRole;
use App\Enums\PaymentStatus;
use App\Enums\ReviewStatus;
use App\Enums\StaffRole;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\ActivityLog;
use App\Models\BscRequest;
use App\Models\Device;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\ServiceRequirement;
use App\Models\User;
use App\Notifications\Bsc\BscStatusUpdated;
use App\Notifications\Bsc\BscToReview;
use App\Services\Guce\GuceClient;
use App\Services\Payment\PaymentEvent;
use App\Services\Push\PushSender;
use App\Support\Admin\RecordAction;
use App\Support\Bsc\BscAbilities;
use App\Support\Bsc\BscFields;
use App\Support\Bsc\RequiredDocuments;
use Database\Seeders\CatalogSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');
    $this->seed(CatalogSeeder::class);
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->member = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    $this->officer = User::factory()->staff(StaffRole::BscOfficer)->create();
});

/** @return list<string> */
function historyOf(BscRequest $bsc): array
{
    return $bsc->statusHistories()->pluck('to')->reverse()->values()->all();
}

function pay(BscRequest $bsc, User $user): Payment
{
    $payment = app(StartPayment::class)->handle($bsc, $user, (string) Str::uuid());

    return app(RecordPaymentEvent::class)->handle('fake', new PaymentEvent($payment->provider_reference, PaymentStatus::Paid, $payment->amount_xof));
}

test('parcours complet sans frais : brouillon, pièces, envoi, contrôle, validation, PDF', function () {
    $bsc = app(CreateBscDraft::class)->handle($this->organization, $this->member);
    expect($bsc)->status->toBe(BscStatus::Draft)->created_by->toBe($this->member->id)->reference->toStartWith('BSC-');

    // Étape par étape, tel que saisi dans un formulaire web.
    app(UpdateBscDraft::class)->handle($bsc, $this->member, ['vessel_name' => 'Navire', 'bill_of_lading' => 'BL-1', 'port_of_loading' => 'beanr', 'port_of_discharge' => 'CIABJ', 'eta' => '2027-01-08']);
    app(UpdateBscDraft::class)->handle($bsc, $this->member, ['goods_description' => 'Pièces', 'hs_code' => '8708.99', 'packaging' => 'container_40',
        'container_numbers' => "mscu 482193-0\r\nMSCU 482207-4\n", 'gross_weight_kg' => '38 400', 'fob_value' => "96\u{202F}500,50", 'currency' => 'EUR']);
    expect($bsc->fresh())->port_of_loading->toBe('BEANR')->container_numbers->toBe(['MSCU 482193-0', 'MSCU 482207-4'])
        ->gross_weight_kg->toBe('38400.00')->fob_value->toBe('96500.50')
        ->and(app(RequiredDocuments::class)->missing($bsc))->toBe([BscDocumentKind::BillOfLading, BscDocumentKind::CommercialInvoice]);

    foreach ([BscDocumentKind::BillOfLading, BscDocumentKind::CommercialInvoice] as $kind) {
        app(AddBscDocument::class)->handle($bsc, $this->member, $kind, uploadOf('piece.pdf'));
    }

    app(SubmitBscRequest::class)->handle($bsc, $this->owner);
    app(TakeBscRequest::class)->handle($bsc, $this->officer);
    expect($bsc->fresh()->assigned_to)->toBe($this->officer->id);

    foreach ($bsc->documents()->get() as $document) {
        app(ReviewBscDocument::class)->handle($document, $this->officer, ReviewStatus::Accepted);
    }

    expect($bsc->fresh()->fee_decision)->toBeNull();
    app(ValidateBscRequest::class)->handle($bsc, $this->officer, BscFeeDecision::Waived);

    $bsc = $bsc->fresh();
    expect($bsc)->status->toBe(BscStatus::Validated)->fee_decision->toBe(BscFeeDecision::Waived)->amount_xof->toBeNull()
        ->validated_by->toBe($this->officer->id)->validated_at->not->toBeNull()
        ->guce_status->toBe(GuceStatus::Simulated)->guce_reference->toBeNull()->guce_sent_at->toBeNull()
        ->and(historyOf($bsc))->toBe(['submitted', 'in_review', 'validated'])
        ->and(Storage::disk('private')->get($bsc->pdf_path))->toStartWith('%PDF-');

    $log = ActivityLog::query()->where('action', 'bsc_request.fee_decided')->sole();
    expect($log)->user_id->toBe($this->officer->id)->changes->toBe(['fee_decision' => 'waived', 'amount_xof' => null]);
});

test('parcours avec frais : rien n’est délivré avant la confirmation du paiement', function () {
    $bsc = bscAt(BscStatus::InReview, $this->organization);
    app(ValidateBscRequest::class)->handle($bsc, $this->officer, BscFeeDecision::Charged, 25000);

    expect($bsc->fresh())->status->toBe(BscStatus::AwaitingPayment)->amount_xof->toBe(25000)->pdf_path->toBeNull()->guce_status->toBeNull()->validated_at->toBeNull()
        ->and(fn () => app(GenerateBscPdf::class)->handle($bsc))->toThrow(ActionRefused::class)
        ->and(ActivityLog::query()->where('action', 'bsc_request.fee_decided')->sole()->changes)->toBe(['fee_decision' => 'charged', 'amount_xof' => 25000]);

    $payment = pay($bsc, $this->owner);

    expect($payment->fresh())->status->toBe(PaymentStatus::Paid)->paid_at->not->toBeNull()->receipt_path->not->toBeNull()
        ->and($bsc->fresh())->status->toBe(BscStatus::Validated)->validated_by->toBe($this->officer->id)->pdf_path->not->toBeNull()
        ->and(historyOf($bsc))->toBe(['awaiting_payment', 'validated'])
        ->and($bsc->statusHistories()->first()->user_id)->toBeNull();
});

test('parcours après complément : l’instructeur reste assigné, la pièce refusée est remplacée', function () {
    $bsc = bscAt(BscStatus::InReview, $this->organization, ['assigned_to' => $this->officer->id, 'submitted_at' => '2026-12-01 08:00:00'], ReviewStatus::Pending);
    [$lading, $invoice] = $bsc->documents;

    app(ReviewBscDocument::class)->handle($lading, $this->officer, ReviewStatus::Accepted);
    app(ReviewBscDocument::class)->handle($invoice, $this->officer, ReviewStatus::Rejected, 'Facture illisible');
    app(RequestBscComplement::class)->handle($bsc, $this->officer, 'Joindre une facture lisible');
    expect($bsc->fresh())->status->toBe(BscStatus::Incomplete)->complement_reason->toBe('Joindre une facture lisible');

    expect(fn () => app(SubmitBscRequest::class)->handle($bsc, $this->owner))->toThrow(ValidationException::class, 'Facture commerciale');
    expect(fn () => app(RemoveBscDocument::class)->handle($lading->fresh(), $this->owner))->toThrow(ActionRefused::class);
    app(RemoveBscDocument::class)->handle($invoice->fresh(), $this->owner);
    app(AddBscDocument::class)->handle($bsc, $this->owner, BscDocumentKind::CommercialInvoice, uploadOf('facture.pdf'));

    $other = User::factory()->staff(StaffRole::BscOfficer)->create();
    Notification::fake();
    app(SubmitBscRequest::class)->handle($bsc, $this->owner);
    Notification::assertSentTo($this->officer, BscToReview::class);
    Notification::assertNotSentTo($other, BscToReview::class);
    expect($bsc->fresh())->complement_reason->toBeNull()->submitted_at->toDateString()->toBe('2026-12-01')->assigned_to->toBe($this->officer->id);

    app(TakeBscRequest::class)->handle($bsc, $this->officer);
    expect(fn () => app(ValidateBscRequest::class)->handle($bsc, $this->officer, BscFeeDecision::Waived))->toThrow(ActionRefused::class); // nouvelle pièce à vérifier
    app(ReviewBscDocument::class)->handle($bsc->documents()->reorder('id', 'desc')->first(), $this->officer, ReviewStatus::Accepted);
    app(ValidateBscRequest::class)->handle($bsc, $this->officer, BscFeeDecision::Charged, 1000);
    pay($bsc, $this->owner);

    expect(historyOf($bsc))->toBe(['incomplete', 'submitted', 'in_review', 'awaiting_payment', 'validated']);
});

test('chaque action n’est possible que depuis ses statuts de départ', function (string $action, array $from) {
    $run = [
        'submit' => fn ($bsc) => app(SubmitBscRequest::class)->handle($bsc, $this->owner),
        'cancel' => fn ($bsc) => app(CancelBscRequest::class)->handle($bsc, $this->owner),
        'take' => fn ($bsc) => app(TakeBscRequest::class)->handle($bsc, $this->officer),
        'complement' => fn ($bsc) => app(RequestBscComplement::class)->handle($bsc, $this->officer, 'Motif'),
        'reject' => fn ($bsc) => app(RejectBscRequest::class)->handle($bsc, $this->officer, 'Motif'),
        'validate sans frais' => fn ($bsc) => app(ValidateBscRequest::class)->handle($bsc, $this->officer, BscFeeDecision::Waived),
        'validate avec frais' => fn ($bsc) => app(ValidateBscRequest::class)->handle($bsc, $this->officer, BscFeeDecision::Charged, 500),
    ][$action];

    foreach (BscStatus::cases() as $status) {
        $bsc = bscAt($status, $this->organization);

        if (in_array($status, $from, true)) {
            $run($bsc);
            expect($bsc->fresh()->status)->not->toBe($status);
        } else {
            expect(fn () => $run($bsc))->toThrow(InvalidTransition::class)
                ->and($bsc->fresh()->status)->toBe($status)->and($bsc->statusHistories()->count())->toBe(0);
        }
    }
})->with([
    ['submit', [BscStatus::Draft, BscStatus::Incomplete]],
    ['cancel', [BscStatus::Draft, BscStatus::Incomplete]],
    ['take', [BscStatus::Submitted]],
    ['complement', [BscStatus::InReview]],
    ['reject', [BscStatus::InReview]],
    ['validate sans frais', [BscStatus::InReview]],
    ['validate avec frais', [BscStatus::InReview]],
]);

test('les actions sans changement de statut sont refusées hors de leur étape', function () {
    foreach (BscStatus::cases() as $status) {
        $bsc = bscAt($status, $this->organization, documents: ReviewStatus::Pending);
        $editable = in_array($status, [BscStatus::Draft, BscStatus::Incomplete], true);
        $open = in_array($status, [BscStatus::Submitted, BscStatus::InReview, BscStatus::Incomplete, BscStatus::AwaitingPayment], true);

        foreach ([
            [fn () => app(UpdateBscDraft::class)->handle($bsc, $this->owner, ['vessel_name' => 'Autre']), $editable],
            [fn () => app(AddBscDocument::class)->handle($bsc, $this->owner, BscDocumentKind::Other, uploadOf('a.pdf')), $editable],
            [fn () => app(RemoveBscDocument::class)->handle($bsc->documents()->first(), $this->owner), $editable],
            [fn () => app(ReviewBscDocument::class)->handle($bsc->documents()->reorder('id', 'desc')->first(), $this->officer, ReviewStatus::Accepted), $status === BscStatus::InReview],
            [fn () => app(AssignBscRequest::class)->handle($bsc, $this->officer, $this->officer), $open],
        ] as [$run, $allowed]) {
            $allowed ? expect($run)->not->toThrow(ActionRefused::class) : expect($run)->toThrow(ActionRefused::class);
        }
    }
});

test('deux décisions simultanées : la seconde, partie d’un écran en retard, est refusée', function () {
    $bsc = bscAt(BscStatus::InReview, $this->organization);
    $stale = BscRequest::query()->find($bsc->id);
    $other = User::factory()->staff(StaffRole::BscOfficer)->create();

    app(ValidateBscRequest::class)->handle($bsc, $this->officer, BscFeeDecision::Charged, 7000);

    expect(fn () => app(ValidateBscRequest::class)->handle($stale, $other, BscFeeDecision::Waived))->toThrow(InvalidTransition::class);
    expect(fn () => app(RejectBscRequest::class)->handle(BscRequest::query()->find($bsc->id), $other, 'Non'))->toThrow(InvalidTransition::class);
    $late = BscRequest::query()->find($bsc->id)->forceFill(['status' => BscStatus::InReview]); // jamais relu
    expect(fn () => app(RequestBscComplement::class)->handle($late, $other, 'Motif'))->toThrow(InvalidTransition::class);

    expect($bsc->fresh())->amount_xof->toBe(7000)->fee_decided_by->toBe($this->officer->id)->and(historyOf($bsc))->toBe(['awaiting_payment'])
        ->and(ActivityLog::query()->where('action', 'bsc_request.fee_decided')->count())->toBe(1);
});

test('la décision de frais est toujours explicite et cohérente', function () {
    $bsc = bscAt(BscStatus::InReview, $this->organization);

    foreach ([[BscFeeDecision::Charged, null], [BscFeeDecision::Charged, 0], [BscFeeDecision::Charged, -5], [BscFeeDecision::Waived, 100]] as [$decision, $amount]) {
        expect(fn () => app(ValidateBscRequest::class)->handle($bsc, $this->officer, $decision, $amount))->toThrow(ValidationException::class);
    }

    foreach ([[], ['amount_xof' => 500], ['fee_decision' => 'charged'], ['fee_decision' => 'charged', 'amount_xof' => '12,5'], ['fee_decision' => 'autre']] as $form) {
        expect(validator($form, ValidateBscRequest::rules())->fails())->toBeTrue();
    }

    expect($bsc->fresh())->status->toBe(BscStatus::InReview)->fee_decision->toBeNull();
});

test('aucune validation tant qu’une pièce est à vérifier, refusée ou absente', function () {
    $validate = fn ($bsc) => fn () => app(ValidateBscRequest::class)->handle($bsc, $this->officer, BscFeeDecision::Waived);

    expect($validate(bscAt(BscStatus::InReview, $this->organization, documents: ReviewStatus::Pending)))->toThrow(ActionRefused::class)
        ->and($validate(bscAt(BscStatus::InReview, $this->organization, documents: ReviewStatus::Rejected)))->toThrow(ActionRefused::class);

    $bsc = bscAt(BscStatus::InReview, $this->organization);
    $bsc->documents->first()->delete();
    expect($validate($bsc))->toThrow(ActionRefused::class);
});

test('le contrôle d’une pièce se corrige, et un refus exige un motif', function () {
    $bsc = bscAt(BscStatus::InReview, $this->organization, documents: ReviewStatus::Pending);
    $document = $bsc->documents->first();
    $review = fn (ReviewStatus $decision, ?string $reason = null) => app(ReviewBscDocument::class)->handle($document, $this->officer, $decision, $reason);

    expect(fn () => $review(ReviewStatus::Rejected, '  '))->toThrow(ValidationException::class);
    $review(ReviewStatus::Rejected, 'Illisible');
    expect($document->fresh())->comment->toBe('Illisible')->reviewed_by->toBe($this->officer->id)->reviewed_at->not->toBeNull();
    expect(fn () => $review(ReviewStatus::Rejected, 'Encore'))->toThrow(InvalidTransition::class);
    $review(ReviewStatus::Accepted);
    expect($document->fresh())->status->toBe(ReviewStatus::Accepted)->comment->toBeNull()
        ->and(fn () => $review(ReviewStatus::Pending))->toThrow(InvalidTransition::class);
});

test('les motifs sont obligatoires pour un complément et un refus', function () {
    $bsc = bscAt(BscStatus::InReview, $this->organization);

    expect(fn () => app(RequestBscComplement::class)->handle($bsc, $this->officer, ' '))->toThrow(ValidationException::class)
        ->and(fn () => app(RejectBscRequest::class)->handle($bsc, $this->officer, ''))->toThrow(ValidationException::class)
        ->and($bsc->fresh()->status)->toBe(BscStatus::InReview);
});

test('seuls les instructeurs BSC et les super administrateurs instruisent', function () {
    $abilities = ['take', 'assign', 'requestComplement', 'validate', 'reject', 'retryDelivery', 'view'];
    $bsc = bscAt(BscStatus::InReview, $this->organization);
    $can = fn (User $user) => array_map(fn ($ability) => $user->can($ability, $bsc), $abilities);

    foreach (StaffRole::cases() as $role) {
        $agent = User::factory()->staff($role)->create();
        $allowed = in_array($role, [StaffRole::BscOfficer, StaffRole::SuperAdmin], true);
        expect($can($agent))->toBe(array_fill(0, 7, $allowed), $role->value)
            ->and($agent->can('viewAny', BscRequest::class))->toBe($allowed)
            ->and($agent->can('review', $bsc->documents->first()))->toBe($allowed)
            ->and($agent->can('update', $bsc) || $agent->can('submit', $bsc) || $agent->can('cancel', $bsc) || $agent->can('pay', $bsc))->toBeFalse();
    }

    expect($can(User::factory()->staff(StaffRole::BscOfficer)->create(['is_active' => false])))->toBe(array_fill(0, 7, false))
        ->and($can($this->owner))->toBe([...array_fill(0, 6, false), true]);

    foreach ([$this->owner, User::factory()->staff(StaffRole::Finance)->create()] as $user) {
        foreach ([
            fn () => app(TakeBscRequest::class)->handle($bsc, $user),
            fn () => app(AssignBscRequest::class)->handle($bsc, $user, $this->officer),
            fn () => app(RequestBscComplement::class)->handle($bsc, $user, 'x'),
            fn () => app(RejectBscRequest::class)->handle($bsc, $user, 'x'),
            fn () => app(ValidateBscRequest::class)->handle($bsc, $user, BscFeeDecision::Waived),
            fn () => app(ReviewBscDocument::class)->handle($bsc->documents()->first(), $user, ReviewStatus::Rejected, 'x'),
            fn () => app(ResendBscToGuce::class)->handle($bsc, $user),
            fn () => app(RetryBscPdf::class)->handle($bsc, $user),
        ] as $run) {
            expect($run)->toThrow(AuthorizationException::class);
        }
    }
});

test('côté chargeur, chaque rôle et chaque état de la structure a ses droits', function () {
    $draft = bscAt(BscStatus::Draft, $this->organization);
    $incomplete = bscAt(BscStatus::Incomplete, $this->organization);
    $due = bscAt(BscStatus::AwaitingPayment, $this->organization, ['fee_decision' => 'charged', 'amount_xof' => 10]);
    $manager = User::factory()->inOrganization($this->organization, OrganizationRole::Manager)->create();
    $stranger = User::factory()->inOrganization()->create();
    $on = fn (User $user, BscRequest $bsc) => array_keys(array_filter(BscAbilities::for($user->fresh(), $bsc->fresh())));

    expect($on($this->owner, $draft))->toBe(['can_edit', 'can_submit', 'can_cancel'])
        ->and($on($manager, $incomplete))->toBe(['can_edit', 'can_submit', 'can_cancel'])
        ->and($on($this->member, $draft))->toBe(['can_edit', 'can_cancel'])
        ->and($on($this->member, $incomplete))->toBe(['can_edit'])
        ->and($on($manager, $due))->toBe(['can_pay'])->and($on($this->member, $due))->toBe([])
        ->and($on($stranger, $draft))->toBe([]);

    expect(fn () => app(SubmitBscRequest::class)->handle($draft, $this->member))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CancelBscRequest::class)->handle($incomplete, $this->member))->toThrow(AuthorizationException::class)
        ->and(fn () => app(UpdateBscDraft::class)->handle($draft, $stranger, []))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CreateBscDraft::class)->handle($this->organization, $stranger))->toThrow(AuthorizationException::class);

    $this->organization->forceFill(['verification_status' => 'pending'])->save();
    expect($on($this->owner, $draft))->toBe(['can_edit', 'can_cancel'])->and($on($this->owner, $due))->toBe([]);

    $this->organization->forceFill(['verification_status' => 'suspended'])->save();
    expect($on($this->owner, $draft))->toBe([])->and($this->owner->fresh()->can('view', $draft->fresh()))->toBeTrue()
        ->and(fn () => app(CreateBscDraft::class)->handle($this->organization->fresh(), $this->owner->fresh()))->toThrow(AuthorizationException::class);
});

test('RecordAction affiche les boutons selon la policy et le statut', function () {
    $this->actingAs($this->officer);
    $available = function (BscRequest $bsc) {
        $button = fn (string $ability, BscStatus $to, array $from = []) => RecordAction::transition($ability, '', '', $bsc, $ability, $to, from: $from)->available;

        return array_keys(array_filter([
            'take' => $button('take', BscStatus::InReview),
            'complement' => $button('requestComplement', BscStatus::Incomplete),
            'validate' => $button('validate', BscStatus::Validated, [BscStatus::InReview]),
            'reject' => $button('reject', BscStatus::Rejected),
        ]));
    };

    expect($available(bscAt(BscStatus::Submitted, $this->organization)))->toBe(['take'])
        ->and($available(bscAt(BscStatus::InReview, $this->organization)))->toBe(['complement', 'validate', 'reject'])
        ->and($available(bscAt(BscStatus::AwaitingPayment, $this->organization)))->toBe([]);

    foreach (bscAt(BscStatus::InReview, $this->organization, documents: ReviewStatus::Pending)->documents as $document) {
        expect(RecordAction::transition('ok', '', '', $document, 'review', ReviewStatus::Accepted)->available)->toBeTrue();
    }

    $this->actingAs($this->owner);
    expect($available(bscAt(BscStatus::InReview, $this->organization)))->toBe([]);
});

test('un dossier se confie seulement à un instructeur actif', function () {
    $bsc = bscAt(BscStatus::InReview, $this->organization);
    $other = User::factory()->staff(StaffRole::BscOfficer)->create();

    app(AssignBscRequest::class)->handle($bsc, $this->officer, $other);
    expect($bsc->fresh()->assigned_to)->toBe($other->id)
        ->and(ActivityLog::query()->where('action', 'bsc_request.assigned')->sole()->changes)->toBe(['agent' => $other->uuid]);

    foreach ([$this->owner, User::factory()->staff(StaffRole::Support)->create(), User::factory()->staff(StaffRole::BscOfficer)->create(['is_active' => false])] as $wrong) {
        expect(fn () => app(AssignBscRequest::class)->handle($bsc, $this->officer, $wrong))->toThrow(ValidationException::class);
    }

    expect(AssignBscRequest::officers()->pluck('id')->all())->toBe([$this->officer->id, $other->id]);
});

test('la soumission contrôle tout, champ par champ', function () {
    $bsc = BscRequest::query()->make()->organization()->associate($this->organization);
    $bsc->save();

    try {
        app(SubmitBscRequest::class)->handle($bsc, $this->owner);
        $this->fail('Dossier vide accepté');
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toEqualCanonicalizing([...BscFields::REQUIRED, 'documents'])
            ->and($e->errors()['documents'])->toHaveCount(2);
    }

    expect(BscFields::missing($bsc))->toBe(BscFields::REQUIRED)->and($bsc->fresh()->status)->toBe(BscStatus::Draft);
});

test('les pièces exigées viennent de la fiche BSC ; une exigence non précisée est citée, pas contrôlée', function () {
    expect(app(RequiredDocuments::class)->unspecified())->toBe(['[Autres pièces à confirmer par l’OIC]']);

    ServiceRequirement::query()->where('document_kind', 'commercial_invoice')->update(['is_mandatory' => false]);
    $this->app->forgetScopedInstances();
    expect(app(RequiredDocuments::class)->kinds())->toBe([BscDocumentKind::BillOfLading]);
});

test('un champ rempli doit être au bon format, même dans un brouillon', function (array $data, string $field) {
    $bsc = bscAt(BscStatus::Draft, $this->organization);

    try {
        app(UpdateBscDraft::class)->handle($bsc, $this->owner, $data);
        $this->fail('Valeur acceptée');
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toContain($field);
    }
})->with([
    [['port_of_loading' => 'Anvers'], 'port_of_loading'],
    [['port_of_loading' => 'CIABJ', 'port_of_discharge' => 'CIABJ'], 'port_of_discharge'],
    [['eta' => '08/01/2027'], 'eta'],
    [['hs_code' => '87'], 'hs_code'],
    [['packaging' => 'carton'], 'packaging'],
    [['containers_count' => 0], 'containers_count'],
    [['container_numbers' => ['ABC']], 'container_numbers.0'],
    [['container_numbers' => ['MSCU 482193-0', 'mscu 482193-0']], 'container_numbers.0'],
    [['gross_weight_kg' => -1], 'gross_weight_kg'],
    [['fob_value' => '96,500'], 'fob_value'], // ambigu : refusé plutôt que lu 96,5
    [['currency' => 'ZZZ'], 'currency'],
]);

test('notifications : les bons destinataires, une seule fois, dans leur langue', function () {
    $english = User::factory()->inOrganization($this->organization)->create(['locale' => 'en']);
    $disabled = User::factory()->inOrganization($this->organization)->create(['is_active' => false]);
    $both = User::factory()->staff(StaffRole::BscOfficer, StaffRole::SuperAdmin)->create();
    $support = User::factory()->staff(StaffRole::Support)->create();
    Device::factory()->for($this->owner)->create(['push_token' => 'jeton']);
    $push = app(PushSender::class);
    $bsc = bscAt(BscStatus::Draft, $this->organization, documents: ReviewStatus::Pending);
    $titles = fn (User $user) => $user->notifications()->get()->sortBy('created_at')->pluck('data.title')->values()->all();

    app(SubmitBscRequest::class)->handle($bsc, $this->owner);
    expect($titles($this->officer))->toBe(['BSC à instruire'])->and($titles($both))->toBe(['BSC à instruire'])->and($titles($support))->toBe([])->and($titles($this->owner))->toBe([]);

    app(TakeBscRequest::class)->handle($bsc, $this->officer);
    app(RequestBscComplement::class)->handle($bsc, $this->officer, 'Motif précis');
    expect($this->owner->notifications()->sole()->data)->toMatchArray(['type' => 'bsc', 'uuid' => $bsc->uuid, 'title' => 'BSC à compléter', 'reason' => 'Motif précis'])
        ->and($titles($english))->toBe(['BSC to complete'])->and($titles($disabled))->toBe([])
        ->and($push->sent)->toHaveCount(1)->and($push->sent[0]['message']->data)->toBe(['type' => 'bsc', 'uuid' => $bsc->uuid]);

    $bsc->forceFill(['status' => BscStatus::InReview])->save();
    $bsc->documents()->update(['status' => ReviewStatus::Accepted]);
    app(ValidateBscRequest::class)->handle($bsc, $this->officer, BscFeeDecision::Charged, 12000);
    $payment = pay($bsc, $this->owner);
    app(RecordPaymentEvent::class)->handle('fake', new PaymentEvent($payment->provider_reference, PaymentStatus::Paid, 12000)); // rejoué

    expect($titles($this->owner))->toEqualCanonicalizing(['BSC à compléter', 'BSC à payer', 'BSC validé'])->and($push->sent)->toHaveCount(3);

    $refused = bscAt(BscStatus::InReview, $this->organization);
    app(RejectBscRequest::class)->handle($refused, $this->officer, 'Doublon');
    expect($titles($this->owner))->toHaveCount(4);

    app()->setLocale('en');
    $mail = (new BscStatusUpdated($bsc->fresh(), BscStatus::AwaitingPayment))->toMail($english);
    expect($mail->subject)->toContain('BSC to pay')->and($mail->render()->toHtml())->toContain('12,000')->toContain('/en/espace/bsc/'.$bsc->uuid);
    expect((new BscToReview($bsc))->toMail($this->officer)->actionUrl)->toEndWith('/admin/bsc/'.$bsc->uuid);
});

test('une panne du GUCE ne défait pas la validation ; un agent la relance', function () {
    $guce = app(GuceClient::class);
    $guce->down = true;
    $bsc = bscAt(BscStatus::InReview, $this->organization);
    app(ValidateBscRequest::class)->handle($bsc, $this->officer, BscFeeDecision::Waived);

    expect($bsc->fresh())->status->toBe(BscStatus::Validated)->guce_status->toBe(GuceStatus::Failed)->pdf_path->not->toBeNull()
        ->and(ActivityLog::query()->where('action', 'bsc_request.guce_failed')->count())->toBe(1);

    $guce->down = false;
    expect(app(ResendBscToGuce::class)->handle($bsc, $this->officer))->guce_status->toBe(GuceStatus::Simulated)->guce_reference->toBeNull()
        ->and($guce->transmitted)->toBe([$bsc->reference])
        ->and(fn () => app(ResendBscToGuce::class)->handle($bsc, $this->officer))->toThrow(ActionRefused::class);
});

test('le PDF se relance s’il a disparu, et n’existe que pour un BSC validé', function () {
    $bsc = bscAt(BscStatus::InReview, $this->organization);
    expect(fn () => app(RetryBscPdf::class)->handle($bsc, $this->officer))->toThrow(ActionRefused::class);

    app(ValidateBscRequest::class)->handle($bsc, $this->officer, BscFeeDecision::Waived);
    $path = $bsc->fresh()->pdf_path;
    Storage::disk('private')->delete($path);
    app(RetryBscPdf::class)->handle($bsc, $this->officer);
    Storage::disk('private')->assertExists($path);

    $html = view('pdf.bsc', ['bsc' => $bsc->fresh()->forceFill(['goods_description' => '<script>x</script>'])->load('organization')])->render();
    expect($html)->toContain('Modèle provisoire — [à fournir]')->toContain($bsc->reference)->toContain('Sans frais')->toContain('&lt;script&gt;')->not->toContain('<script>');
});

test('seul un paiement confirmé du dossier le valide', function () {
    $bsc = bscAt(BscStatus::AwaitingPayment, $this->organization, ['fee_decision' => 'charged', 'amount_xof' => 10]);
    $pending = Payment::factory()->for($this->organization)->create(['payable_id' => $bsc->id, 'payable_type' => 'bsc_request']);
    expect(fn () => app(CompleteBscPayment::class)->handle($bsc, $pending))->toThrow(LogicException::class);

    $elsewhere = Payment::factory()->for($this->organization)->create();
    $elsewhere->forceFill(['status' => PaymentStatus::Paid])->save();
    expect(fn () => app(CompleteBscPayment::class)->handle($bsc, $elsewhere))->toThrow(LogicException::class)
        ->and($bsc->fresh()->status)->toBe(BscStatus::AwaitingPayment);
});

test('sur le web, un refus ramène à la page avec un message', function () {
    $bsc = bscAt(BscStatus::Submitted, $this->organization);
    Route::post('/_bsc', fn () => app(UpdateBscDraft::class)->handle($bsc, $this->owner, []))->middleware('web');

    $this->from('/aide')->post('/_bsc')->assertRedirect('/aide')->assertSessionHas('error', fn (string $message) => str_contains($message, 'Soumis'));
});

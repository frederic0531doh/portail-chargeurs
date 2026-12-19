<?php

use App\Actions\Bsc\CorrectBscFees;
use App\Actions\Bsc\ValidateBscRequest;
use App\Actions\Payment\StartPayment;
use App\Enums\BscFeeDecision;
use App\Enums\BscStatus;
use App\Enums\GuceStatus;
use App\Enums\PaymentStatus;
use App\Enums\StaffRole;
use App\Events\BscStatusChanged;
use App\Events\PaymentToRegularize;
use App\Exceptions\ActionRefused;
use App\Models\ActivityLog;
use App\Models\BscRequest;
use App\Models\Device;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\Bsc\BscAmountCorrected;
use App\Notifications\Bsc\BscStatusUpdated;
use App\Notifications\Payment\PaymentNeedsRegularization;
use App\Services\Payment\Checkout;
use App\Services\Payment\FakePaymentGateway;
use App\Services\Payment\PaymentGateway;
use App\Services\Push\PushSender;
use Database\Seeders\CatalogSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('private');
    $this->seed(CatalogSeeder::class);
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->officer = User::factory()->staff(StaffRole::BscOfficer)->create();
    $this->bsc = bscAt(BscStatus::AwaitingPayment, $this->organization, ['fee_decision' => 'charged', 'amount_xof' => 25000]);

    $this->correct = fn (?int $amount, ?int $current = 25000, string $reason = 'Erreur de saisie', ?User $by = null) => app(CorrectBscFees::class)->handle(
        BscRequest::query()->find($this->bsc->id), $by ?? $this->officer, $current, $amount === null ? BscFeeDecision::Waived : BscFeeDecision::Charged, $amount, $reason,
    );
    $this->start = fn (?string $key = null) => app(StartPayment::class)->handle($this->bsc, $this->owner, $key ?? (string) Str::uuid());
    $this->announce = fn (Payment $payment, string $status = 'paid', ?int $amount = null) => paymentWebhook(
        ['reference' => $payment->fresh()->provider_reference, 'status' => $status, 'amount_xof' => $amount ?? $payment->amount_xof],
    );
    $this->alerts = fn (User $user) => $user->notifications()->where('type', PaymentNeedsRegularization::class)->get();
});

test('un nouveau montant remplace l’ancien, au journal avec son motif, et se paie', function () {
    $old = ($this->start)();
    $agent = User::factory()->staff(StaffRole::SuperAdmin)->create();
    ($this->correct)(30000, reason: '  Motif interne  ', by: $agent);

    expect($this->bsc->fresh())->status->toBe(BscStatus::AwaitingPayment)->amount_xof->toBe(30000)->fee_decision->toBe(BscFeeDecision::Charged)
        ->fee_decided_by->toBe($agent->id)->fee_decided_at->not->toBeNull()
        ->and($old->fresh()->status)->toBe(PaymentStatus::Cancelled);

    $log = ActivityLog::query()->where('action', 'bsc_request.fee_corrected')->sole();
    expect($log)->user_id->toBe($agent->id)
        ->changes->toBe(['previous_amount_xof' => 25000, 'fee_decision' => 'charged', 'amount_xof' => 30000, 'reason' => 'Motif interne']);

    $new = ($this->start)();
    expect($new->is($old))->toBeFalse()->and($new->amount_xof)->toBe(30000);
    ($this->announce)($new)->assertOk();
    expect($this->bsc->fresh())->status->toBe(BscStatus::Validated)->validated_by->toBe($agent->id);
});

test('« sans frais » valide aussitôt le BSC, avec PDF et GUCE', function () {
    $old = ($this->start)();
    ($this->correct)(null);

    expect($this->bsc->fresh())->status->toBe(BscStatus::Validated)->fee_decision->toBe(BscFeeDecision::Waived)->amount_xof->toBeNull()
        ->validated_by->toBe($this->officer->id)->pdf_path->not->toBeNull()->guce_status->toBe(GuceStatus::Simulated)
        ->and($old->fresh()->status)->toBe(PaymentStatus::Cancelled)
        ->and($this->owner->notifications()->sole()->data['status'])->toBe('validated');

    // L'argent de l'ancien montant arrive après la validation.
    $finance = User::factory()->staff(StaffRole::Finance)->create();
    ($this->announce)($old)->assertConflict();
    expect(($this->alerts)($finance))->toHaveCount(1)->and($old->fresh()->status)->toBe(PaymentStatus::Cancelled);
});

test('la correction n’est possible qu’en attente de paiement', function () {
    foreach (BscStatus::cases() as $status) {
        if ($status !== BscStatus::AwaitingPayment) {
            $this->bsc->forceFill(['status' => $status])->save();
            expect(fn () => ($this->correct)(30000))->toThrow(ActionRefused::class, $status->label())
                ->and(fn () => ($this->correct)(null))->toThrow(ActionRefused::class)
                ->and($this->bsc->fresh())->status->toBe($status)->amount_xof->toBe(25000);
        }
    }
});

test('un paiement confirmé interdit la correction', function () {
    $payment = ($this->start)();
    ($this->announce)($payment)->assertOk();
    expect(fn () => ($this->correct)(30000))->toThrow(ActionRefused::class);

    $this->bsc->fresh()->forceFill(['status' => BscStatus::AwaitingPayment])->save(); // état incohérent : le paiement suffit à refuser
    expect(fn () => ($this->correct)(null))->toThrow(ActionRefused::class, __('domain.payment_already_paid'))
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Paid)->and($this->bsc->fresh()->amount_xof)->toBe(25000);
});

test('montant identique, motif vide ou montant incohérent : refus sans effet', function () {
    $payment = ($this->start)();

    expect(fn () => ($this->correct)(25000))->toThrow(ValidationException::class, __('domain.bsc_fee_unchanged'));
    foreach ([fn () => ($this->correct)(30000, reason: '   '), fn () => ($this->correct)(0), fn () => ($this->correct)(30000, reason: str_repeat('a', 2001))] as $run) {
        expect($run)->toThrow(ValidationException::class);
    }
    expect(fn () => app(CorrectBscFees::class)->handle($this->bsc, $this->officer, 25000, BscFeeDecision::Waived, 10, 'Motif'))->toThrow(ValidationException::class);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Pending)->and($this->bsc->fresh()->amount_xof)->toBe(25000)
        ->and($this->owner->notifications()->count())->toBe(0)->and(ActivityLog::query()->where('action', 'bsc_request.fee_corrected')->exists())->toBeFalse();
});

test('seuls les agents BSC et les super administrateurs corrigent les frais', function () {
    foreach (StaffRole::cases() as $role) {
        $allowed = in_array($role, [StaffRole::BscOfficer, StaffRole::SuperAdmin], true);
        expect(User::factory()->staff($role)->create()->can('correctFees', $this->bsc))->toBe($allowed, $role->value);
    }

    foreach ([$this->owner, User::factory()->staff(StaffRole::Finance)->create()] as $user) {
        expect(fn () => ($this->correct)(null, by: $user))->toThrow(AuthorizationException::class);
    }
    expect($this->bsc->fresh()->status)->toBe(BscStatus::AwaitingPayment);
});

test('deux corrections : celle qui part d’un montant dépassé est refusée', function () {
    $other = User::factory()->staff(StaffRole::BscOfficer)->create();
    ($this->correct)(30000);

    expect(fn () => ($this->correct)(28000, by: $other))->toThrow(ActionRefused::class, __('domain.bsc_fee_outdated'))
        ->and(fn () => ($this->correct)(null, by: $other))->toThrow(ActionRefused::class)
        ->and($this->bsc->fresh())->amount_xof->toBe(30000)->fee_decided_by->toBe($this->officer->id);

    ($this->correct)(28000, 30000, by: $other);
    expect($this->bsc->fresh())->amount_xof->toBe(28000)->fee_decided_by->toBe($other->id);
});

test('l’argent de l’ancien montant ne valide rien et n’est signalé qu’une fois, à la finance et aux super administrateurs', function () {
    $finance = User::factory()->staff(StaffRole::Finance)->create();
    $super = User::factory()->staff(StaffRole::SuperAdmin, StaffRole::Finance)->create();
    $disabled = User::factory()->staff(StaffRole::Finance)->create(['is_active' => false]);
    $old = ($this->start)();
    ($this->correct)(30000);

    foreach (range(1, 3) as $ignored) {
        ($this->announce)($old)->assertConflict()->assertJsonPath('code', 'payment.invalid_transition');
    }

    expect($this->bsc->fresh()->status)->toBe(BscStatus::AwaitingPayment)->and($old->fresh())->status->toBe(PaymentStatus::Cancelled)->paid_at->toBeNull()
        ->and(($this->alerts)($finance)->sole()->data)->toMatchArray(['type' => 'payment', 'uuid' => $old->uuid, 'reference' => $this->bsc->reference, 'amount_xof' => 25000])
        ->and(($this->alerts)($super))->toHaveCount(1);
    foreach ([$disabled, $this->officer, $this->owner] as $user) {
        expect(($this->alerts)($user))->toHaveCount(0);
    }
    expect(ActivityLog::query()->where('action', 'payment.refused')->sole()->changes)
        ->toBe(['cause' => 'payment.invalid_transition', 'announced' => 'paid', 'amount_xof' => 25000]);

    // Le nouveau montant reste payable.
    ($this->announce)(($this->start)())->assertOk();
    expect($this->bsc->fresh()->status)->toBe(BscStatus::Validated);
});

test('un montant rétabli ne réactive pas le paiement annulé', function () {
    $old = ($this->start)();
    ($this->correct)(30000);
    ($this->correct)(25000, 30000);

    ($this->announce)($old)->assertConflict();
    expect($this->bsc->fresh()->status)->toBe(BscStatus::AwaitingPayment)->and(($this->start)()->is($old))->toBeFalse();
});

test('l’échec ou l’expiration d’un paiement annulé est sans effet', function () {
    $old = ($this->start)();
    ($this->correct)(30000);

    ($this->announce)($old, 'failed')->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect(ActivityLog::query()->where('action', 'payment.refused')->exists())->toBeFalse();
});

test('la confirmation exige le montant dû du dossier à cet instant', function () {
    $finance = User::factory()->staff(StaffRole::Finance)->create();
    $payment = ($this->start)();
    $this->bsc->forceFill(['amount_xof' => 30000])->save(); // hors de l'action : le paiement est resté en attente

    ($this->announce)($payment)->assertUnprocessable()->assertJsonPath('code', 'payment.amount_mismatch');
    $this->bsc->forceFill(['fee_decision' => 'waived', 'amount_xof' => null])->save();
    ($this->announce)($payment)->assertConflict()->assertJsonPath('code', 'payment.not_due');

    expect($this->bsc->fresh()->status)->toBe(BscStatus::AwaitingPayment)->and($payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and(($this->alerts)($finance))->toHaveCount(1);
});

test('une annonce d’échec refusée n’alerte personne ; un autre montant reçu est un autre signalement', function () {
    $finance = User::factory()->staff(StaffRole::Finance)->create();
    $payment = ($this->start)();

    ($this->announce)($payment, 'failed', 1)->assertUnprocessable();
    expect(($this->alerts)($finance))->toHaveCount(0);

    ($this->announce)($payment, 'paid', 1)->assertUnprocessable();
    ($this->announce)($payment, 'paid', 2)->assertUnprocessable();
    expect(($this->alerts)($finance))->toHaveCount(2);
});

test('un paiement remboursé ne relance aucun signalement quand sa confirmation est rejouée', function () {
    $finance = User::factory()->staff(StaffRole::Finance)->create();
    $payment = ($this->start)();
    ($this->announce)($payment)->assertOk();
    $payment->fresh()->transitionTo(PaymentStatus::Refunded);

    ($this->announce)($payment)->assertOk()->assertJsonPath('data.status', 'refunded');
    expect(($this->alerts)($finance))->toHaveCount(0);
});

test('si le signalement échoue, le rejeu du webhook le refait', function () {
    $finance = User::factory()->staff(StaffRole::Finance)->create();
    $old = ($this->start)();
    ($this->correct)(30000);

    $broken = true;
    Event::listen(function (PaymentToRegularize $event) use (&$broken) {
        throw_if($broken, RuntimeException::class, 'Panne');
    });
    ($this->announce)($old)->assertServerError();
    expect(ActivityLog::query()->where('action', 'payment.refused')->exists())->toBeFalse();

    $broken = false;
    ($this->announce)($old)->assertConflict();
    expect(($this->alerts)($finance))->toHaveCount(1);
});

test('correction pendant l’ouverture de la page : l’adresse n’est pas donnée, mais un paiement tardif reste reconnu', function () {
    $correct = $this->correct;
    $this->app->instance(PaymentGateway::class, new class($correct) extends FakePaymentGateway
    {
        public function __construct(private Closure $correct)
        {
            parent::__construct();
        }

        public function createCheckout(Payment $payment): Checkout
        {
            if ($payment->amount_xof === 25000) {
                ($this->correct)(30000);
            }

            return parent::createCheckout($payment);
        }
    });

    asShipper($this->owner);
    $pay = fn () => $this->postJson('/api/v1/payments', ['payable_type' => 'bsc', 'payable_uuid' => $this->bsc->uuid], ['Idempotency-Key' => (string) Str::uuid()]);
    $pay()->assertConflict()->assertJsonPath('code', 'payment.amount_changed')->assertJsonMissingPath('checkout_url');

    $old = Payment::query()->sole();
    $pay()->assertCreated()->assertJsonPath('payment.amount_xof', 30000);
    ($this->announce)($old)->assertConflict()->assertJsonPath('code', 'payment.invalid_transition');
    expect($this->bsc->fresh()->status)->toBe(BscStatus::AwaitingPayment);
});

test('panne entre la réservation et l’ouverture, puis correction : le paiement réservé n’est pas repris', function () {
    $gateway = app(PaymentGateway::class);
    $gateway->down = true;
    $key = (string) Str::uuid();
    expect(fn () => ($this->start)($key))->toThrow(ActionRefused::class);
    $reserved = Payment::query()->sole();
    ($this->correct)(30000);
    $gateway->down = false;

    // L'ancien formulaire ne paie pas le nouveau montant à l'insu du chargeur.
    expect(fn () => ($this->start)($key))->toThrow(ActionRefused::class, __('domain.idempotency_key_reused'))
        ->and(($this->start)())->amount_xof->toBe(30000)
        ->and($reserved->fresh())->status->toBe(PaymentStatus::Cancelled)->checkout_url->toBeNull();
});

test('le chargeur est prévenu du nouveau montant, dans sa langue, sans le motif', function () {
    $english = User::factory()->inOrganization($this->organization)->create(['locale' => 'en']);
    $disabled = User::factory()->inOrganization($this->organization)->create(['is_active' => false]);
    Device::factory()->for($this->owner)->create(['push_token' => 'jeton']);
    ($this->correct)(30000, reason: 'Secret interne');
    ($this->correct)(1200000, 30000, 'Secret interne');

    $bodies = $this->owner->notifications()->get()->pluck('data.body')->implode(' ');
    expect($bodies)->toContain("30\u{00A0}000\u{00A0}FCFA")->toContain("1\u{00A0}200\u{00A0}000\u{00A0}FCFA")
        ->and($english->notifications()->get()->pluck('data.body')->implode(' '))->toContain('has been corrected')->toContain('1,200,000')
        ->and($disabled->notifications()->count())->toBe(0)
        ->and(app(PushSender::class)->sent)->toHaveCount(2);

    $mail = (new BscAmountCorrected($this->bsc->fresh(), 30000))->toMail($this->owner);
    expect($mail->render()->toHtml())->toContain('30')->toContain('/espace/bsc/'.$this->bsc->uuid);

    asShipper($this->owner);
    expect($this->getJson("/api/v1/bsc/{$this->bsc->uuid}")->assertOk()->getContent().$this->getJson("/api/v1/bsc/{$this->bsc->uuid}/history")->assertOk()->getContent()
        .json_encode($this->owner->notifications()->get()->pluck('data')))->not->toContain('Secret interne');
});

test('un e-mail « BSC à payer » resté en file n’annonce pas un montant nul après « sans frais »', function () {
    ($this->correct)(null);
    expect((new BscStatusUpdated($this->bsc->fresh(), BscStatus::AwaitingPayment))->toMail($this->owner)->render()->toHtml())->not->toContain('Montant à payer');
});

test('l’écran du chargeur et l’API montrent le nouveau montant et le paiement annulé', function () {
    $old = ($this->start)();
    ($this->correct)(30000, reason: 'Secret interne');
    $page = 'http://localhost/espace/bsc/'.$this->bsc->uuid;

    $this->actingAs($this->owner)->get($page)->assertOk()
        ->assertSee("30\u{00A0}000\u{00A0}FCFA")->assertDontSee("25\u{00A0}000")->assertSee('Annulé')->assertSee('/paiement"', false)
        ->assertDontSee('Paiement simulé')->assertDontSee(__('portail.bsc.payment.failed'))->assertDontSee('Secret interne');

    asShipper($this->owner);
    $this->getJson("/api/v1/bsc/{$this->bsc->uuid}")->assertJsonPath('data.amount_xof', 30000)->assertJsonPath('data.actions.can_pay', true)
        ->assertJsonPath('data.payment.uuid', $old->uuid)->assertJsonPath('data.payment.status', 'cancelled')->assertJsonPath('data.payment.checkout_url', null);

    ($this->correct)(null, 30000, 'Secret interne');
    $this->actingAs($this->owner)->get($page)->assertOk()->assertSee('Sans frais')->assertDontSee('/paiement"', false)->assertDontSee('Secret interne');
});

test('l’e-mail « BSC validé » ne dit « aucun frais » que pour un dossier sans frais', function (Closure $validate, bool $mentioned) {
    Notification::fake();
    $validate->call($this);
    expect($this->bsc->fresh()->status)->toBe(BscStatus::Validated);

    Notification::assertSentTo($this->owner, BscStatusUpdated::class, function (BscStatusUpdated $sent) use ($mentioned) {
        if ($sent->status !== BscStatus::Validated) {
            return false;
        }

        $notification = new BscStatusUpdated($sent->bsc->fresh(), $sent->status); // relu en base, comme dans la file

        foreach (['fr' => 'Aucun frais n’est à payer pour ce dossier.', 'en' => 'No fee is due for this file.'] as $locale => $sentence) {
            app()->setLocale($locale);
            expect(in_array($sentence, $notification->toMail($this->owner)->introLines, true))->toBe($mentioned)
                ->and($notification->toArray($this->owner)['body'])->not->toContain($sentence)
                ->and($notification->toPush($this->owner)->body)->not->toContain($sentence);
        }

        return true;
    });
})->with([
    'sans frais dès la validation' => [function () {
        $this->bsc->forceFill(['status' => BscStatus::InReview, 'fee_decision' => null, 'amount_xof' => null])->save();
        app(ValidateBscRequest::class)->handle($this->bsc, $this->officer, BscFeeDecision::Waived);
    }, true],
    'sans frais après une correction' => [fn () => ($this->correct)(null), true],
    'payé' => [fn () => ($this->announce)(($this->start)())->assertOk(), false],
    'décision nulle' => [function () {
        $this->bsc->forceFill(['status' => BscStatus::Validated, 'fee_decision' => null, 'amount_xof' => null])->save();
        BscStatusChanged::dispatch($this->bsc);
    }, false],
]);

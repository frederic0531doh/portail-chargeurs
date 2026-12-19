<?php

use App\Actions\Bsc\ValidateBscRequest;
use App\Actions\Payment\StartPayment;
use App\Enums\BscFeeDecision;
use App\Enums\BscStatus;
use App\Enums\GuceStatus;
use App\Enums\OrganizationRole;
use App\Enums\PaymentStatus;
use App\Enums\StaffRole;
use App\Exceptions\ConnectorUnavailable;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Services\Guce\FakeGuceClient;
use App\Services\Guce\GuceClient;
use App\Services\Payment\FakePaymentGateway;
use App\Services\Payment\PaymentGateway;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');
    $this->seed(CatalogSeeder::class);
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->bsc = bscAt(BscStatus::AwaitingPayment, $this->organization, ['fee_decision' => 'charged', 'amount_xof' => 25000]);
    asShipper($this->owner);
    $this->start = fn (array $data = [], ?string $key = null) => $this->postJson('/api/v1/payments',
        ['payable_type' => 'bsc', 'payable_uuid' => $this->bsc->uuid, ...$data], ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    $this->event = fn (Payment $payment, array $data = []) => ['reference' => $payment->provider_reference, 'status' => 'paid', 'amount_xof' => $payment->amount_xof, ...$data];
});

test('le montant vient du dossier, même si le client en envoie un autre', function () {
    ($this->start)(['amount_xof' => 1, 'amount' => 1, 'status' => 'paid'])->assertCreated()
        ->assertJsonPath('payment.amount_xof', 25000)->assertJsonPath('payment.status', 'pending')
        ->assertJsonPath('payment.payable_type', 'bsc')->assertJsonPath('payment.payable_uuid', $this->bsc->uuid)
        ->assertJsonPath('checkout_url', 'https://paiement-simule.invalid/'.Payment::query()->sole()->uuid);

    expect(Payment::query()->sole())->amount_xof->toBe(25000)->organization_id->toBe($this->organization->id)->created_by->toBe($this->owner->id)
        ->and($this->bsc->fresh()->status)->toBe(BscStatus::AwaitingPayment);
});

test('une clé rejouée, ou un second essai, ne double pas le paiement', function () {
    $key = (string) Str::uuid();
    $uuid = ($this->start)(key: $key)->assertCreated()->json('payment.uuid');
    ($this->start)(key: $key)->assertCreated()->assertHeader('Idempotency-Replayed', 'true')->assertJsonPath('payment.uuid', $uuid);
    ($this->start)()->assertOk()->assertJsonPath('payment.uuid', $uuid);
    $this->postJson('/api/v1/payments', ['payable_type' => 'bsc', 'payable_uuid' => $this->bsc->uuid])->assertBadRequest();
    expect(Payment::query()->count())->toBe(1);
});

test('la clé d’un autre paiement est refusée sans rien révéler', function () {
    $key = (string) Str::uuid();
    Payment::factory()->create(['idempotency_key' => $key]);
    ($this->start)(key: $key)->assertUnprocessable()->assertJsonPath('code', 'idempotency.key_reused');
});

test('validation, droits et accès d’une autre structure', function () {
    ($this->start)(['payable_type' => 'carte'])->assertUnprocessable()->assertJsonValidationErrors('payable_type');
    ($this->start)(['payable_uuid' => 'x'])->assertUnprocessable();
    ($this->start)(['payable_uuid' => (string) Str::uuid()])->assertNotFound();
    $payment = Payment::query()->where('uuid', ($this->start)()->json('payment.uuid'))->sole();

    asShipper(User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create());
    ($this->start)()->assertForbidden();
    $this->getJson("/api/v1/payments/{$payment->uuid}")->assertOk();

    asShipper(User::factory()->inOrganization()->create());
    ($this->start)()->assertNotFound();
    $this->getJson("/api/v1/payments/{$payment->uuid}")->assertNotFound();
    $this->getJson("/api/v1/payments/{$payment->uuid}/receipt")->assertNotFound();
    $this->getJson(url()->temporarySignedRoute('api.v1.payments.receipt.download', now()->addMinute(), ['payment' => $payment->uuid]))->assertNotFound();

    expect(User::factory()->staff(StaffRole::Finance)->create()->can('view', $payment))->toBeTrue()
        ->and(User::factory()->staff(StaffRole::BscOfficer)->create()->can('view', $payment))->toBeFalse();
});

test('rien à payer hors du statut « en attente de paiement »', function () {
    foreach (BscStatus::cases() as $status) {
        if ($status !== BscStatus::AwaitingPayment) {
            $this->bsc->forceFill(['status' => $status])->save();
            ($this->start)()->assertConflict()->assertJsonPath('code', 'payment.not_due');
        }
    }
    expect(Payment::query()->count())->toBe(0);
});

test('parcours mobile : paiement, webhook, rejeu, PDF et reçu', function () {
    $payment = Payment::query()->where('uuid', ($this->start)()->json('payment.uuid'))->sole();
    $this->getJson("/api/v1/payments/{$payment->uuid}/receipt")->assertConflict()->assertJsonPath('code', 'payment.not_paid');

    paymentWebhook(($this->event)($payment))->assertOk()->assertJsonPath('data.status', 'paid');
    $paidAt = $payment->fresh()->paid_at;
    $histories = $this->bsc->statusHistories()->count();
    $this->travel(1)->minutes();
    paymentWebhook(($this->event)($payment))->assertOk();
    expect($this->bsc->fresh()->status)->toBe(BscStatus::Validated)->and($this->bsc->statusHistories()->count())->toBe($histories)
        ->and($payment->fresh()->paid_at->eq($paidAt))->toBeTrue()
        ->and($this->owner->notifications()->where('data->status', 'validated')->count())->toBe(1);

    asShipper($this->owner);
    ($this->start)()->assertConflict()->assertJsonPath('code', 'payment.already_paid');
    $this->getJson("/api/v1/bsc/{$this->bsc->uuid}")->assertJsonPath('data.payment.status', 'paid')->assertJsonPath('data.guce.status', 'simulated')
        ->assertJsonPath('data.guce.reference', null)->assertJsonPath('data.actions.can_download_pdf', true);
    $link = $this->getJson("/api/v1/payments/{$payment->uuid}/receipt")->assertOk()->json('data.download_url');
    expect($this->get($link)->assertOk()->streamedContent())->toStartWith('%PDF-');
    expect(view('pdf.receipt', ['payment' => $payment->fresh()->load('organization', 'payable')])->render())->toContain('Paiement simulé')->toContain('[à fournir]');
});

test('un webhook mal signé, trop ancien, altéré ou d’un autre prestataire est refusé', function () {
    $payment = Payment::query()->where('uuid', ($this->start)()->json('payment.uuid'))->sole();
    $event = ($this->event)($payment);
    $content = json_encode($event);

    foreach (['', 'faux', now()->getTimestamp().'.abc', FakePaymentGateway::sign($content, now()->subMinutes(6)->getTimestamp()), FakePaymentGateway::sign($content.' ')] as $signature) {
        paymentWebhook($event, $signature)->assertUnauthorized()->assertJsonPath('code', 'payment.invalid_signature');
    }

    paymentWebhook($event, provider: 'autre')->assertNotFound();
    paymentWebhook([...$event, 'reference' => 'inconnue'])->assertNotFound();
    paymentWebhook([...$event, 'status' => 'refunded'])->assertUnprocessable();
    expect($payment->fresh()->status)->toBe(PaymentStatus::Pending)->and($this->bsc->fresh()->status)->toBe(BscStatus::AwaitingPayment);
});

test('un montant annoncé différent est refusé et journalisé', function () {
    $payment = Payment::query()->where('uuid', ($this->start)()->json('payment.uuid'))->sole();
    paymentWebhook(($this->event)($payment, ['amount_xof' => 1]))->assertUnprocessable()->assertJsonPath('code', 'payment.amount_mismatch');

    expect($this->bsc->fresh()->status)->toBe(BscStatus::AwaitingPayment)->and($payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and(ActivityLog::query()->where('action', 'payment.refused')->sole()->changes['cause'])->toBe('payment.amount_mismatch');
});

test('après un échec, un nouveau paiement est possible ; jamais deux paiements confirmés', function () {
    $first = Payment::query()->where('uuid', ($this->start)()->json('payment.uuid'))->sole();
    paymentWebhook(($this->event)($first, ['status' => 'failed']))->assertOk()->assertJsonPath('data.status', 'failed');
    expect($this->bsc->fresh()->status)->toBe(BscStatus::AwaitingPayment);

    asShipper($this->owner);
    $second = Payment::query()->where('uuid', ($this->start)()->assertCreated()->json('payment.uuid'))->sole();
    expect($second->is($first))->toBeFalse();
    paymentWebhook(($this->event)($second))->assertOk();
    paymentWebhook(($this->event)($first))->assertConflict()->assertJsonPath('code', 'payment.invalid_transition');

    // Un troisième paiement resté en attente chez le prestataire.
    $third = Payment::factory()->for($this->organization)->create(['payable_id' => $this->bsc->id, 'payable_type' => 'bsc_request', 'amount_xof' => 25000]);
    $third->forceFill(['provider' => 'fake', 'provider_reference' => 'TARDIF'])->save();
    paymentWebhook(($this->event)($third))->assertConflict()->assertJsonPath('code', 'payment.already_paid');
    expect(Payment::query()->where('status', PaymentStatus::Paid)->count())->toBe(1)
        ->and(fn () => $third->forceFill(['paid_key' => $second->fresh()->paid_key])->save())->toThrow(UniqueConstraintViolationException::class);
});

test('une panne du prestataire laisse reprendre le même paiement', function () {
    $gateway = app(PaymentGateway::class);
    $gateway->down = true;
    $key = (string) Str::uuid();
    ($this->start)(key: $key)->assertServiceUnavailable()->assertJsonPath('code', 'payment.unavailable');

    $gateway->down = false;
    ($this->start)(key: $key)->assertOk()->assertJsonPath('checkout_url', 'https://paiement-simule.invalid/'.Payment::query()->sole()->uuid);
});

test('le webhook passe pendant la maintenance', function () {
    $payment = Payment::query()->where('uuid', ($this->start)()->json('payment.uuid'))->sole();
    Setting::put('maintenance', ['enabled' => true]);
    paymentWebhook(($this->event)($payment))->assertOk();
});

test('les connecteurs factices sont refusés en production', function () {
    $gateway = app(PaymentGateway::class);
    $guce = app(GuceClient::class);
    $payment = app(StartPayment::class)->handle($this->bsc, $this->owner, (string) Str::uuid());
    $this->app->detectEnvironment(fn () => 'production');

    expect(fn () => new FakePaymentGateway)->toThrow(ConnectorUnavailable::class)->and(fn () => new FakeGuceClient)->toThrow(ConnectorUnavailable::class)
        // même construits avant
        ->and(fn () => $gateway->createCheckout($payment))->toThrow(ConnectorUnavailable::class)
        ->and(fn () => $gateway->readWebhook(request()))->toThrow(ConnectorUnavailable::class)
        ->and(fn () => $guce->transmit($this->bsc))->toThrow(ConnectorUnavailable::class);

    $this->app->forgetInstance(PaymentGateway::class);
    $this->app->forgetInstance(GuceClient::class);
    ($this->start)()->assertServiceUnavailable()->assertJsonPath('code', 'payment.unavailable');
    paymentWebhook(($this->event)($payment))->assertServiceUnavailable();
    $this->artisan('portail:simulate-payment', ['payment' => $payment->uuid])->assertFailed();
    expect($payment->fresh()->status)->toBe(PaymentStatus::Pending)->and($this->bsc->fresh()->status)->toBe(BscStatus::AwaitingPayment);

    // Sans frais : validé, transmission en échec, jamais simulée.
    $free = bscAt(BscStatus::InReview, $this->organization);
    app(ValidateBscRequest::class)->handle($free, User::factory()->staff(StaffRole::BscOfficer)->create(), BscFeeDecision::Waived);
    expect($free->fresh())->status->toBe(BscStatus::Validated)->guce_status->toBe(GuceStatus::Failed)->guce_reference->toBeNull();
});

test('un connecteur inconnu est traité comme absent', function () {
    config(['portail.connectors.payment' => 'inconnu']);
    $this->app->forgetInstance(PaymentGateway::class);
    ($this->start)()->assertServiceUnavailable()->assertJsonPath('code', 'payment.unavailable');
});

test('portail:simulate-payment remplace le prestataire en développement', function () {
    $payment = app(StartPayment::class)->handle($this->bsc, $this->owner, (string) Str::uuid());
    $this->artisan('portail:simulate-payment', ['payment' => $payment->uuid])->assertSuccessful();
    expect($this->bsc->fresh()->status)->toBe(BscStatus::Validated);
    $this->artisan('portail:simulate-payment', ['payment' => $payment->uuid, '--failed' => true])->assertFailed();
    $this->artisan('portail:simulate-payment', ['payment' => (string) Str::uuid()])->assertFailed();
});

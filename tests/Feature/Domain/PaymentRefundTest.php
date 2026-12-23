<?php

use App\Actions\Payment\ExportPayments;
use App\Actions\Payment\RecordPaymentEvent;
use App\Actions\Payment\RecordPaymentRefund;
use App\Actions\Payment\StartPayment;
use App\Actions\ShipperCard\RefuseShipperCardRequest;
use App\Actions\ShipperCard\RequestShipperCard;
use App\Enums\BscStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipperCardStatus;
use App\Enums\StaffRole;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\Payment\PaymentNeedsRegularization;
use App\Notifications\Payment\PaymentRefundRecorded;
use App\Services\Payment\PaymentEvent;
use App\Services\Push\PushChannel;
use App\Support\Payment\AccountingExport;
use App\Support\Payment\PaymentJournal;
use App\Support\Payment\PaymentSearch;
use App\Support\ShipperCard\CardAbilities;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Paiements : lecture de l'OIC, remboursement enregistré et son effet sur le dossier, export comptable. */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create(['legal_name' => '=Société Démo SA', 'ncc' => 'CI-0001']);
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->finance = User::factory()->staff(StaffRole::Finance)->create();
    $this->pay = function ($payable): Payment {
        $payment = app(StartPayment::class)->handle($payable, $this->owner, (string) Str::uuid());

        return app(RecordPaymentEvent::class)->handle('fake', new PaymentEvent($payment->provider_reference, PaymentStatus::Paid, $payment->amount_xof));
    };
    $this->refund = fn (Payment $payment, ?User $by = null, array $data = []) => app(RecordPaymentRefund::class)
        ->handle($payment, $by ?? $this->finance, ['reason' => 'Dossier refusé par l’OIC', 'transfer_reference' => 'VIR-2027-001', ...$data]);
    $this->code = function (Closure $run): string {
        try {
            $run();
        } catch (ActionRefused|InvalidTransition $e) {
            return $e->errorCode;
        }

        return 'aucune erreur';
    };
});

test('remboursement d’un BSC payé : paiement remboursé, BSC toujours validé, payeur prévenu, motif hors du journal', function () {
    $bsc = bscAt(BscStatus::AwaitingPayment, $this->organization, ['fee_decision' => 'charged', 'amount_xof' => 25000]);
    $payment = ($this->pay)($bsc);
    expect($bsc->fresh()->status)->toBe(BscStatus::Validated);

    expect(fn () => ($this->refund)($payment, data: ['reason' => ' ', 'transfer_reference' => str_repeat('x', 101)]))->toThrow(ValidationException::class);
    ($this->refund)($payment);

    expect($payment->fresh())
        ->status->toBe(PaymentStatus::Refunded)->refunded_by->toBe($this->finance->id)->refunded_at->not->toBeNull()
        ->refund_reason->toBe('Dossier refusé par l’OIC')->refund_reference->toBe('VIR-2027-001')->paid_key->not->toBeNull()
        ->and($payment->statusHistories()->first()->only(['from', 'to', 'comment']))->toBe(['from' => 'paid', 'to' => 'refunded', 'comment' => 'Dossier refusé par l’OIC'])
        ->and($bsc->fresh()->status)->toBe(BscStatus::Validated)
        ->and(ActivityLog::query()->where('action', 'payment.refund_recorded')->sole()->changes)->toBe(['amount_xof' => 25000])
        ->and(ActivityLog::query()->get()->toJson())->not->toContain('refusé')->not->toContain('VIR-2027');

    Notification::assertSentTo($this->owner, PaymentRefundRecorded::class, function (PaymentRefundRecorded $n, array $channels) use ($bsc) {
        $data = $n->toArray($this->owner);

        return $channels === ['database', 'mail', PushChannel::class] && $data['event'] === 'refunded'
            && str_contains($data['body'], $bsc->reference) && str_contains(json_encode($n->toMail($this->owner)->toArray()), 'VIR-2027-001');
    });

    // Rien à rembourser deux fois, ni un paiement non confirmé.
    expect(($this->code)(fn () => ($this->refund)($payment->fresh())))->toBe('payment.invalid_transition');
    $pending = Payment::factory()->for($this->organization)->create(['payable_id' => $bsc->id, 'amount_xof' => 10]);
    expect(($this->code)(fn () => ($this->refund)($pending)))->toBe('payment.invalid_transition');
});

test('carte remboursée : plus payable en ligne, refus de la demande de nouveau possible, paiement annoncé ensuite à régulariser', function () {
    config(['portail.settings.shipper_card.fee_xof' => 15000]);
    $officer = User::factory()->staff(StaffRole::AccountOfficer)->create();
    $card = app(RequestShipperCard::class)->handle($this->organization, $this->owner);
    $payment = ($this->pay)($card);

    expect(($this->code)(fn () => app(RefuseShipperCardRequest::class)->handle($card->fresh(), $officer, 'Motif')))->toBe('payment.already_paid');

    $second = Payment::factory()->for($this->organization)->create([
        'payable_type' => 'shipper_card', 'payable_id' => $card->id, 'amount_xof' => 15000, 'provider' => 'fake', 'provider_reference' => 'FAKE-2',
    ]);
    ($this->refund)($payment);
    $card = $card->fresh();

    expect($card->status)->toBe(ShipperCardStatus::Pending)
        ->and($card->hasConfirmedPayment())->toBeFalse()
        ->and(CardAbilities::for($this->owner, $card)['can_pay'])->toBeFalse()
        ->and(($this->code)(fn () => app(StartPayment::class)->handle($card, $this->owner, (string) Str::uuid())))->toBe('payment.refunded');

    // Un autre paiement annoncé réussi pour la même demande est refusé et signalé à finance.
    expect(($this->code)(fn () => app(RecordPaymentEvent::class)->handle('fake', new PaymentEvent('FAKE-2', PaymentStatus::Paid, 15000))))->toBe('payment.refunded')
        ->and($second->fresh()->status)->toBe(PaymentStatus::Pending);
    Notification::assertSentTo($this->finance, PaymentNeedsRegularization::class);

    app(RefuseShipperCardRequest::class)->handle($card, $officer, 'Demande retirée, remboursée');
    expect($card->fresh()->status)->toBe(ShipperCardStatus::Refused);
});

test('droits : finance et super administrateur ; ni un autre agent, ni un chargeur', function () {
    $payment = Payment::factory()->for($this->organization)->create(['status' => PaymentStatus::Paid, 'paid_at' => now()]);
    $admin = User::factory()->staff(StaffRole::SuperAdmin)->create();
    $bscOfficer = User::factory()->staff(StaffRole::BscOfficer)->create();

    foreach ([$this->finance, $admin] as $user) {
        expect(Gate::forUser($user)->allows('viewAny', Payment::class))->toBeTrue()
            ->and(Gate::forUser($user)->allows('view', $payment))->toBeTrue()
            ->and(Gate::forUser($user)->allows('refund', $payment))->toBeTrue()
            ->and(Gate::forUser($user)->allows('export', Payment::class))->toBeTrue();
    }

    expect(Gate::forUser($bscOfficer)->inspect('view', $payment)->status())->toBe(404)
        ->and(Gate::forUser($this->owner)->allows('view', $payment))->toBeTrue()
        ->and(Gate::forUser($this->owner)->allows('downloadReceipt', $payment))->toBeTrue()
        ->and(Gate::forUser($this->owner)->allows('refund', $payment))->toBeFalse()
        ->and(Gate::forUser($this->owner)->allows('viewAny', Payment::class))->toBeFalse()
        ->and(fn () => ($this->refund)($payment, $bscOfficer))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->refund)($payment, $this->owner))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ExportPayments::class)->handle($bscOfficer, ['from' => '2027-01-01', 'to' => '2027-01-31']))->toThrow(AuthorizationException::class);
});

test('lecture de l’OIC : filtres de la liste et journal des événements d’un paiement', function () {
    $bsc = bscAt(BscStatus::AwaitingPayment, $this->organization, ['fee_decision' => 'charged', 'amount_xof' => 25000]);
    $paid = ($this->pay)($bsc);
    $other = Organization::factory()->verified()->create();
    $card = cardAt(ShipperCardStatus::Pending, $other, ['amount_xof' => 5000]);
    $old = Payment::factory()->for($other)->create(['payable_type' => 'shipper_card', 'payable_id' => $card->id, 'status' => PaymentStatus::Failed, 'created_at' => '2026-12-01 10:00:00']);

    $uuids = fn (array $filters) => PaymentSearch::query($filters)->pluck('uuid')->all();

    expect($uuids([]))->toBe([$old->uuid, $paid->uuid])
        ->and($uuids(['status' => 'paid']))->toBe([$paid->uuid])
        ->and($uuids(['type' => 'shipper_card']))->toBe([$old->uuid])
        ->and($uuids(['organization' => $other->uuid]))->toBe([$old->uuid])
        ->and($uuids(['from' => '2027-01-01', 'to' => '2027-01-10']))->toBe([$paid->uuid])
        ->and($uuids(['to' => '2026-12-31']))->toBe([$old->uuid])
        ->and($uuids(['provider' => 'fake']))->toBe([$paid->uuid])
        ->and($uuids(['q' => $paid->provider_reference]))->toBe([$paid->uuid])
        ->and($uuids(['q' => strtoupper($old->uuid)]))->toBe([$old->uuid]);

    ($this->refund)($paid);
    expect(PaymentJournal::for($paid)->pluck('action')->all())->toBe(['payment.created', 'payment.paid', 'payment.refunded', 'payment.refund_recorded']);
});

test('export comptable : CSV UTF-8 avec BOM, séparateur ;, formules neutralisées, période obligatoire et limitée, journal', function () {
    $bsc = bscAt(BscStatus::AwaitingPayment, $this->organization, ['fee_decision' => 'charged', 'amount_xof' => 25000]);
    $paid = ($this->pay)($bsc);
    ($this->refund)($paid, data: ['transfer_reference' => '-VIR']);
    Payment::factory()->for($this->organization)->create(['created_at' => '2026-11-15 10:00:00']);

    expect(fn () => app(ExportPayments::class)->handle($this->finance, []))->toThrow(ValidationException::class)
        ->and(fn () => app(ExportPayments::class)->handle($this->finance, ['from' => '2026-01-01', 'to' => '2027-01-10']))->toThrow(ValidationException::class);

    $response = app(ExportPayments::class)->handle($this->finance, ['from' => '2027-01-01', 'to' => '2027-01-31']);
    ob_start();
    $response->sendContent();
    $csv = ob_get_clean();
    $lines = explode("\n", trim($csv));

    expect($csv)->toStartWith("\xEF\xBB\xBF")
        ->and($response->headers->get('Content-Disposition'))->toContain('paiements-20270101-20270131.csv')
        ->and($lines)->toHaveCount(2)
        ->and(str_getcsv(substr($lines[0], 3), ';', '"', ''))->toBe(AccountingExport::header())
        ->and(str_getcsv($lines[1], ';', '"', ''))->toMatchArray([
            0 => $paid->uuid, 1 => $bsc->reference, 2 => 'bsc', 3 => "'=Société Démo SA", 4 => 'CI-0001', 5 => '25000', 6 => 'Remboursé', 7 => 'fake', 12 => "'-VIR",
        ])
        ->and(ActivityLog::query()->where('action', 'payments.exported')->sole()->changes)->toBe(['rows' => 1, 'from' => '2027-01-01', 'to' => '2027-01-31']);
});

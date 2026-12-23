<?php

use App\Actions\Payment\RecordPaymentEvent;
use App\Actions\Payment\StartPayment;
use App\Enums\BscStatus;
use App\Enums\PaymentStatus;
use App\Enums\StaffRole;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\Payment\PaymentRefundRecorded;
use App\Services\Payment\PaymentEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create(['legal_name' => 'Ivoire Négoce', 'ncc' => 'CI-0001']);
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->finance = confirmedAgent(StaffRole::Finance);
    $this->bsc = bscAt(BscStatus::AwaitingPayment, $this->organization, ['fee_decision' => 'charged', 'amount_xof' => 25000]);
    $payment = app(StartPayment::class)->handle($this->bsc, $this->owner, (string) Str::uuid());
    $this->payment = app(RecordPaymentEvent::class)->handle('fake', new PaymentEvent($payment->provider_reference, PaymentStatus::Paid, $payment->amount_xof));
});

test('la liste montre référence, dossier, structure, montant en FCFA et statut, avec ses filtres', function () {
    $other = Payment::factory()->create(['amount_xof' => 1250]);
    $this->actingAs($this->finance);

    $this->get(route('admin.payments.index'))->assertOk()
        ->assertSee($this->payment->provider_reference)->assertSee($this->bsc->reference)->assertSee('Ivoire Négoce')
        ->assertSee("25\u{00A0}000\u{00A0}FCFA")->assertSee('Payé')
        ->assertDontSee(route('admin.bsc.show', $this->bsc));

    $this->get(route('admin.payments.index', ['status' => 'paid']))->assertSee($this->bsc->reference)->assertDontSee("1\u{00A0}250\u{00A0}FCFA");
    $this->get(route('admin.payments.index', ['organization' => $this->organization->uuid]))->assertSee($this->bsc->reference)->assertDontSee("1\u{00A0}250\u{00A0}FCFA");
    $this->get(route('admin.payments.index', ['from' => '2027-01-11']))->assertDontSee($this->bsc->reference);
    $this->get(route('admin.payments.index', ['status' => 'inconnu']))->assertOk()->assertSee('Filtre ignoré');

    // Un super administrateur voit le lien vers la fiche du BSC.
    $this->actingAs(confirmedAgent(StaffRole::SuperAdmin))->get(route('admin.payments.index'))->assertSee(route('admin.bsc.show', $this->bsc));
});

test('fiche : paiement, dossier, journal du prestataire et reçu', function () {
    Storage::disk('private')->put('receipts/recu.pdf', PDF_BYTES);
    $this->payment->forceFill(['receipt_path' => 'receipts/recu.pdf'])->save();
    $this->actingAs($this->finance);

    $this->get(route('admin.payments.show', $this->payment))->assertOk()
        ->assertSee($this->bsc->reference)->assertSee('Paiement commencé')->assertSee('Paiement confirmé par le prestataire')
        ->assertSee('Enregistrer un remboursement')->assertSee('hors ligne')->assertSee('ne pourra plus être payé en ligne')
        ->assertSee('Télécharger le reçu');
    $this->get(route('admin.payments.receipt', $this->payment))->assertOk()->assertDownload('recu-'.$this->payment->uuid.'.pdf');
});

test('enregistrer un remboursement : paiement remboursé, dossier inchangé, payeur prévenu, motif affiché', function () {
    $this->actingAs($this->finance)->post(route('admin.payments.refund', $this->payment), [
        '_action' => 'refund', 'reason' => 'Dossier annulé par l’OIC', 'transfer_reference' => 'VIR-2027-001',
    ])->assertRedirect(route('admin.payments.show', $this->payment))->assertSessionHas('success');

    expect($this->payment->fresh())->status->toBe(PaymentStatus::Refunded)->refund_reference->toBe('VIR-2027-001')->refunded_by->toBe($this->finance->id)
        ->and($this->bsc->fresh()->status)->toBe(BscStatus::Validated)
        ->and(ActivityLog::query()->where('action', 'payment.refund_recorded')->where('user_id', $this->finance->id)->exists())->toBeTrue();
    Notification::assertSentTo($this->owner, PaymentRefundRecorded::class);

    $this->get(route('admin.payments.show', $this->payment))->assertSee('Remboursement enregistré le')
        ->assertSee('Dossier annulé par l’OIC')->assertSee('VIR-2027-001')->assertSee('ne se paie plus en ligne')
        ->assertDontSee('data-dialog-open="action-refund"', false);

    // Une seconde fois : transition impossible, en flash.
    $this->post(route('admin.payments.refund', $this->payment), ['reason' => 'Encore', 'transfer_reference' => 'VIR-2'])
        ->assertSessionHas('error');
    expect($this->payment->fresh()->refund_reference)->toBe('VIR-2027-001');
});

test('remboursement : motif et référence obligatoires', function () {
    $this->actingAs($this->finance)->post(route('admin.payments.refund', $this->payment), ['_action' => 'refund', 'reason' => '', 'transfer_reference' => str_repeat('x', 101)])
        ->assertSessionHasErrors(['reason', 'transfer_reference']);

    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Paid);
});

test('export comptable : en-tête et une ligne ; période absente ou trop longue refusée', function () {
    $this->actingAs($this->finance);

    $response = $this->get(route('admin.payments.export', ['from' => '2027-01-01', 'to' => '2027-01-31']))->assertOk()->assertDownload('paiements-20270101-20270131.csv');
    $lines = array_values(array_filter(explode("\n", str_replace("\xEF\xBB\xBF", '', $response->streamedContent()))));

    expect($lines)->toHaveCount(2)
        ->and($lines[0])->toStartWith('Identifiant;Dossier;Type;Structure;NCC;"Montant (FCFA)"')
        ->and($lines[1])->toContain($this->payment->uuid)->toContain($this->bsc->reference)->toContain('25000')
        ->and(ActivityLog::query()->where('action', 'payments.exported')->sole()->changes)->toMatchArray(['rows' => 1]);

    $this->get(route('admin.payments.export', ['from' => '2026-01-01', 'to' => '2027-01-31']))
        ->assertRedirect()->assertSessionHasErrors(['to' => __('domain.payment_export_period', ['days' => 366])], errorBag: 'export');
    $this->get(route('admin.payments.export'))->assertRedirect()->assertSessionHasErrors(['from', 'to'], errorBag: 'export');
});

test('rôles : support, éditeur et instructeur BSC reçoivent 403 ; un invité est redirigé', function () {
    foreach ([StaffRole::Support, StaffRole::Editor, StaffRole::BscOfficer] as $role) {
        $this->actingAs(confirmedAgent($role));
        $this->get(route('admin.payments.index'))->assertForbidden();
        $this->get(route('admin.payments.show', $this->payment))->assertForbidden();
        $this->post(route('admin.payments.refund', $this->payment), ['reason' => 'x', 'transfer_reference' => 'y'])->assertForbidden();
        $this->get(route('admin.payments.export', ['from' => '2027-01-01', 'to' => '2027-01-31']))->assertForbidden();
    }

    auth()->logout();
    $this->get(route('admin.payments.index'))->assertRedirect(route('admin.login'));
    $this->actingAs(confirmedAgent(StaffRole::SuperAdmin))->get(route('admin.payments.show', $this->payment))->assertOk();
});

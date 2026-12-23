<?php

use App\Actions\Payment\RecordPaymentEvent;
use App\Actions\Payment\StartPayment;
use App\Actions\ShipperCard\GenerateShipperCardPdf;
use App\Actions\ShipperCard\IssueShipperCard;
use App\Actions\ShipperCard\ReactivateShipperCard;
use App\Actions\ShipperCard\RegenerateShipperCardPdf;
use App\Actions\ShipperCard\RenewShipperCard;
use App\Actions\ShipperCard\RequestShipperCard;
use App\Actions\ShipperCard\RequestShipperCardRenewal;
use App\Actions\ShipperCard\SuspendShipperCard;
use App\Enums\OrganizationRole;
use App\Enums\PaymentStatus;
use App\Enums\ShipperCardStatus;
use App\Enums\StaffRole;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\ShipperCard;
use App\Models\User;
use App\Notifications\ShipperCard\ShipperCardRenewalDue;
use App\Notifications\ShipperCard\ShipperCardToReview;
use App\Notifications\ShipperCard\ShipperCardUpdated;
use App\Services\Payment\PaymentEvent;
use App\Support\ShipperCard\CardVerification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-01-10 09:00:00');
    Storage::fake('private');
    Notification::fake();
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->manager = User::factory()->inOrganization($this->organization, OrganizationRole::Manager)->create();
    $this->member = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    $this->officer = User::factory()->staff(StaffRole::AccountOfficer)->create();
    $this->refusal = function (Closure $run): string {
        try {
            $run();
        } catch (ActionRefused|InvalidTransition $e) {
            return $e->errorCode;
        }

        return 'aucune erreur';
    };
    $this->pay = function (ShipperCard $card): Payment {
        $payment = app(StartPayment::class)->handle($card, $this->owner, (string) Str::uuid());

        return app(RecordPaymentEvent::class)->handle('fake', new PaymentEvent($payment->provider_reference, PaymentStatus::Paid, $payment->amount_xof));
    };
});

test('sans tarif : la demande part à l’OIC sans paiement, une seule carte par structure', function () {
    $card = app(RequestShipperCard::class)->handle($this->organization, $this->manager);

    expect($card)->status->toBe(ShipperCardStatus::Pending)->amount_xof->toBeNull()->number->toBeNull()
        ->and($card->requested_at->toDateTimeString())->toBe('2027-01-10 09:00:00')
        ->and($card->amountDue())->toBeNull()
        ->and(ActivityLog::query()->where('action', 'shipper_card.requested')->sole()->user_id)->toBe($this->manager->id);
    Notification::assertSentTo($this->officer, ShipperCardToReview::class, fn ($notification) => ! $notification->renewal);

    expect(($this->refusal)(fn () => app(RequestShipperCard::class)->handle($this->organization, $this->owner)))->toBe('shipper_card.already_exists');
});

test('seuls le titulaire et le gestionnaire d’une structure vérifiée demandent la carte', function () {
    expect(fn () => app(RequestShipperCard::class)->handle($this->organization, $this->member))->toThrow(AuthorizationException::class)
        ->and(fn () => app(RequestShipperCard::class)->handle(Organization::factory()->verified()->create(), $this->owner))->toThrow(AuthorizationException::class)
        ->and(fn () => app(RequestShipperCard::class)->handle($this->organization, $this->officer))->toThrow(AuthorizationException::class);

    $pending = Organization::factory()->create();
    $owner = User::factory()->inOrganization($pending)->create();
    expect(fn () => app(RequestShipperCard::class)->handle($pending, $owner))->toThrow(AuthorizationException::class)
        ->and(ShipperCard::query()->count())->toBe(0);
});

test('émission par l’OIC : numéro saisi, échéance saisie, QR code, PDF et notifications', function () {
    $card = cardAt(ShipperCardStatus::Pending, $this->organization);
    $issue = app(IssueShipperCard::class);

    expect(fn () => $issue->handle($card, User::factory()->staff(StaffRole::DutOfficer)->create(), 'CARTE-1', '2028-01-09'))->toThrow(AuthorizationException::class)
        ->and(fn () => $issue->handle($card, $this->owner, 'CARTE-1', '2028-01-09'))->toThrow(AuthorizationException::class);

    // Durée de validité [à fournir] : l'échéance est obligatoire, et future.
    expect(fn () => $issue->handle($card, $this->officer, 'CARTE-1'))->toThrow(ValidationException::class)
        ->and(fn () => $issue->handle($card, $this->officer, 'CARTE-1', '2027-01-10'))->toThrow(ValidationException::class)
        ->and(fn () => $issue->handle($card, $this->officer, '  ', '2028-01-09'))->toThrow(ValidationException::class);
    cardAt(ShipperCardStatus::Active, Organization::factory()->verified()->create(), ['number' => 'PRIS']);
    expect(fn () => $issue->handle($card, $this->officer, 'PRIS', '2028-01-09'))->toThrow(ValidationException::class);

    $issue->handle($card, User::factory()->staff(StaffRole::SuperAdmin)->create(), ' CARTE   2027-001 ', '2028-01-09');

    expect($card->fresh())->status->toBe(ShipperCardStatus::Active)->number->toBe('CARTE 2027-001')->requested_at->toBeNull()
        ->qr_token->toHaveLength(40)->pdf_path->toStartWith("shipper-cards/{$card->uuid}/")
        ->and($card->fresh()->expires_at->toIso8601String())->toBe('2028-01-09T23:59:59+00:00')
        ->and($card->fresh()->verificationUrl())->toContain('/verifier/carte/')
        ->and(Storage::disk('private')->exists($card->fresh()->pdf_path))->toBeTrue()
        ->and($card->statusHistories()->sole()->only(['from', 'to']))->toBe(['from' => 'pending', 'to' => 'active'])
        ->and(ActivityLog::query()->where('action', 'shipper_card.issued')->sole()->changes)->toBe(['number' => 'CARTE 2027-001', 'expires_at' => '2028-01-09']);
    Notification::assertSentTo([$this->owner, $this->manager], ShipperCardUpdated::class, fn ($notification) => $notification->change === 'issued');
    Notification::assertNotSentTo($this->member, ShipperCardUpdated::class);

    expect(($this->refusal)(fn () => $issue->handle($card, $this->officer, 'CARTE-2', '2028-01-09')))->toBe('shipper_card.invalid_transition');
});

test('durée de validité connue : l’échéance est proposée ; une échéance proche donne « À renouveler »', function () {
    config(['portail.settings.shipper_card.validity_months' => 12]);
    $card = app(IssueShipperCard::class)->handle(cardAt(ShipperCardStatus::Pending, $this->organization), $this->officer, 'C-1');
    expect($card->expires_at->toDateString())->toBe('2028-01-10')->and($card->status)->toBe(ShipperCardStatus::Active);

    $soon = app(IssueShipperCard::class)->handle(cardAt(ShipperCardStatus::Pending, Organization::factory()->verified()->create()), $this->officer, 'C-2', '2027-02-15');
    expect($soon->status)->toBe(ShipperCardStatus::Expiring)
        ->and($soon->statusHistories()->pluck('to')->all())->toBe(['expiring', 'active']);
});

test('avec tarif : paiement avant l’émission, puis un paiement par renouvellement', function () {
    config(['portail.settings.shipper_card.fee_xof' => 15000]);
    $card = app(RequestShipperCard::class)->handle($this->organization, $this->owner);
    expect($card->amountDue())->toBe(15000);
    Notification::assertNothingSentTo($this->officer);

    expect(($this->refusal)(fn () => app(IssueShipperCard::class)->handle($card, $this->officer, 'C-1', '2028-01-09')))->toBe('shipper_card.payment_required');
    ($this->pay)($card);
    Notification::assertSentTo($this->officer, ShipperCardToReview::class);

    app(IssueShipperCard::class)->handle($card, $this->officer, 'C-1', '2028-01-09');
    expect($card->fresh()->amountDue())->toBeNull();

    // Renouvellement : nouvelle demande, nouveau paiement (clé propre à la demande).
    config(['portail.settings.shipper_card.fee_xof' => 20000]);
    $this->travel(1)->days();
    app(RequestShipperCardRenewal::class)->handle($card, $this->manager);
    expect($card->fresh())->amount_xof->toBe(20000)->status->toBe(ShipperCardStatus::Active)
        ->and($card->fresh()->hasConfirmedPayment())->toBeFalse()
        ->and(($this->refusal)(fn () => app(RenewShipperCard::class)->handle($card, $this->officer, '2029-01-09')))->toBe('shipper_card.payment_required');

    ($this->pay)($card->fresh());
    app(RenewShipperCard::class)->handle($card, $this->officer, '2029-01-09');

    expect(Payment::query()->where('status', PaymentStatus::Paid)->pluck('amount_xof')->all())->toBe([15000, 20000])
        ->and(Payment::query()->distinct()->count('paid_key'))->toBe(2)
        ->and($card->fresh()->expires_at->toDateString())->toBe('2029-01-09');
});

test('renouvellement : demande unique, depuis une carte active, à renouveler ou expirée', function () {
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['expires_at' => '2027-12-31 23:59:59', 'reminder_days' => 60, 'pdf_path' => 'ancien.pdf']);
    $renewal = app(RequestShipperCardRenewal::class);

    expect(fn () => $renewal->handle($card, $this->member))->toThrow(AuthorizationException::class);
    $renewal->handle($card, $this->owner);
    expect($card->fresh()->hasOpenRequest())->toBeTrue()
        ->and(($this->refusal)(fn () => $renewal->handle($card, $this->owner)))->toBe('shipper_card.renewal_pending')
        ->and(ActivityLog::query()->where('action', 'shipper_card.renewal_requested')->count())->toBe(1);
    Notification::assertSentTo($this->officer, ShipperCardToReview::class, fn ($notification) => $notification->renewal);

    // L'échéance nouvelle suit l'échéance en cours.
    expect(fn () => app(RenewShipperCard::class)->handle($card, $this->officer, '2027-12-31'))->toThrow(ValidationException::class);
    app(RenewShipperCard::class)->handle($card, $this->officer, '2028-12-31');
    expect($card->fresh())->status->toBe(ShipperCardStatus::Active)->requested_at->toBeNull()->reminder_days->toBeNull()
        ->and($card->fresh()->pdf_path)->not->toBe('ancien.pdf')
        ->and($card->statusHistories()->first()->only(['from', 'to']))->toBe(['from' => 'active', 'to' => 'active']);
    Notification::assertSentTo($this->owner, ShipperCardUpdated::class, fn ($notification) => $notification->change === 'renewed');

    $expired = cardAt(ShipperCardStatus::Expired, Organization::factory()->verified()->create(), ['expires_at' => '2026-12-31 23:59:59']);
    app(RenewShipperCard::class)->handle($expired, $this->officer, '2027-01-11'); // sans demande : règlement au guichet
    expect($expired->fresh()->status)->toBe(ShipperCardStatus::Expiring);

    foreach ([ShipperCardStatus::Pending, ShipperCardStatus::Suspended] as $status) {
        $other = cardAt($status, Organization::factory()->verified()->create());
        expect(($this->refusal)(fn () => app(RenewShipperCard::class)->handle($other, $this->officer, '2028-06-30')))->toBe('shipper_card.invalid_transition');
    }
});

test('une carte en attente ou suspendue ne se renouvelle pas', function (ShipperCardStatus $status) {
    $card = cardAt($status, $this->organization);

    expect(($this->refusal)(fn () => app(RequestShipperCardRenewal::class)->handle($card, $this->owner)))->toBe('shipper_card.invalid_transition');
})->with([ShipperCardStatus::Pending, ShipperCardStatus::Suspended]);

test('suspension avec motif, puis réactivation selon l’échéance', function () {
    $card = cardAt(ShipperCardStatus::Expiring, $this->organization, ['expires_at' => '2027-02-01 23:59:59']);

    expect(fn () => app(SuspendShipperCard::class)->handle($card, $this->officer, '  '))->toThrow(ValidationException::class)
        ->and(fn () => app(SuspendShipperCard::class)->handle($card, $this->owner, 'Motif'))->toThrow(AuthorizationException::class);
    app(SuspendShipperCard::class)->handle($card, $this->officer, 'Pièces à mettre à jour');

    expect($card->fresh())->status->toBe(ShipperCardStatus::Suspended)->suspension_reason->toBe('Pièces à mettre à jour')
        ->and($card->fresh()->hasDocument())->toBeFalse()
        ->and($card->statusHistories()->first()->comment)->toBe('Pièces à mettre à jour')
        ->and(ActivityLog::query()->where('action', 'shipper_card.suspended')->sole()->changes)->toBe(['from' => 'expiring', 'to' => 'suspended'])
        ->and(($this->refusal)(fn () => app(SuspendShipperCard::class)->handle($card, $this->officer, 'Encore')))->toBe('shipper_card.invalid_transition');
    Notification::assertSentTo($this->owner, ShipperCardUpdated::class, fn ($notification) => $notification->change === 'suspended' && $notification->reason === 'Pièces à mettre à jour');

    app(ReactivateShipperCard::class)->handle($card, $this->officer);
    expect($card->fresh())->status->toBe(ShipperCardStatus::Expiring)->suspension_reason->toBeNull()
        ->and(($this->refusal)(fn () => app(ReactivateShipperCard::class)->handle($card, $this->officer)))->toBe('shipper_card.invalid_transition');
    Notification::assertSentTo($this->manager, ShipperCardUpdated::class, fn ($notification) => $notification->change === 'reactivated');

    $late = cardAt(ShipperCardStatus::Suspended, Organization::factory()->verified()->create(), ['expires_at' => '2027-01-01 23:59:59']);
    expect(app(ReactivateShipperCard::class)->handle($late, $this->officer)->status)->toBe(ShipperCardStatus::Expired);
});

test('tâche planifiée : à renouveler à J-60, rappels J-60, J-30 et J-7 au titulaire, puis expirée', function () {
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['expires_at' => '2027-03-12 23:59:59']); // J-61
    $run = fn () => $this->artisan('portail:shipper-cards')->assertSuccessful();
    $reminders = fn () => Notification::sent($this->owner, ShipperCardRenewalDue::class)->map->threshold->all();

    $run();
    expect($card->fresh()->status)->toBe(ShipperCardStatus::Active)->and($reminders())->toBe([]);

    $this->travelTo('2027-01-11 07:00:00'); // J-60
    $run();
    $run();
    expect($card->fresh())->status->toBe(ShipperCardStatus::Expiring)->reminder_days->toBe(60)->and($reminders())->toBe([60]);
    Notification::assertNotSentTo([$this->manager, $this->member], ShipperCardRenewalDue::class);

    $this->travelTo('2027-02-12 07:00:00'); // J-28 : le J-30 manqué est rattrapé
    $run();
    $this->travelTo('2027-03-05 07:00:00'); // J-7
    $run();
    expect($reminders())->toBe([60, 30, 7])
        ->and(ActivityLog::query()->where('action', 'shipper_card.reminder_sent')->pluck('changes')->all())->toBe([['days' => 60], ['days' => 30], ['days' => 7]]);

    $this->travelTo('2027-03-12 23:00:00'); // dernier jour : encore valable
    $run();
    expect($card->fresh()->status)->toBe(ShipperCardStatus::Expiring);
    Notification::assertNotSentTo($this->owner, ShipperCardUpdated::class);

    $this->travelTo('2027-03-13 07:00:00');
    $run();
    expect($card->fresh()->status)->toBe(ShipperCardStatus::Expired)
        ->and(ActivityLog::query()->where('action', 'shipper_card.expired')->sole()->channel->value)->toBe('system');
    Notification::assertSentTo([$this->owner, $this->manager], ShipperCardUpdated::class, fn ($notification) => $notification->change === 'expired');
});

test('tâche planifiée : une carte active déjà échue passe par « À renouveler » ; une carte suspendue ou en cours de renouvellement est laissée', function () {
    $late = cardAt(ShipperCardStatus::Active, $this->organization, ['expires_at' => '2027-01-01 23:59:59']);
    $suspended = cardAt(ShipperCardStatus::Suspended, Organization::factory()->verified()->create(), ['expires_at' => '2027-01-01 23:59:59']);
    $renewing = cardAt(ShipperCardStatus::Expiring, Organization::factory()->verified()->create(), ['expires_at' => '2027-01-20 23:59:59', 'requested_at' => now()]);

    $this->artisan('portail:shipper-cards')->expectsOutputToContain('cartes expirées : 1')->assertSuccessful();

    expect($late->statusHistories()->pluck('to')->all())->toBe(['expired', 'expiring'])
        ->and($suspended->fresh()->status)->toBe(ShipperCardStatus::Suspended)
        ->and($renewing->fresh()->status)->toBe(ShipperCardStatus::Expiring);
    Notification::assertSentTo([$this->owner, $this->manager], ShipperCardUpdated::class, fn ($notification) => $notification->card->is($late));
    Notification::assertCount(2);
});

test('PDF : préparé une fois, refait à la demande d’un agent, jamais pour une carte suspendue', function () {
    $card = cardAt(ShipperCardStatus::Active, $this->organization);
    app(GenerateShipperCardPdf::class)->handle($card);
    $path = $card->fresh()->pdf_path;
    expect(Storage::disk('private')->get($path))->toStartWith('%PDF');

    Storage::disk('private')->put($path, 'altéré');
    app(GenerateShipperCardPdf::class)->handle($card);
    expect(Storage::disk('private')->get($path))->toBe('altéré');

    expect(fn () => app(RegenerateShipperCardPdf::class)->handle($card, User::factory()->staff(StaffRole::DutOfficer)->create()))->toThrow(AuthorizationException::class);
    app(RegenerateShipperCardPdf::class)->handle($card, $this->officer);
    expect(Storage::disk('private')->get($path))->toStartWith('%PDF')
        ->and(ActivityLog::query()->where('action', 'shipper_card.pdf_regenerated')->sole()->user_id)->toBe($this->officer->id);

    $suspended = cardAt(ShipperCardStatus::Suspended, Organization::factory()->verified()->create());
    app(GenerateShipperCardPdf::class)->handle($suspended);
    expect($suspended->fresh()->pdf_path)->toBeNull()
        ->and(($this->refusal)(fn () => app(RegenerateShipperCardPdf::class)->handle($suspended, $this->officer)))->toBe('shipper_card.no_document');
});

test('vérification publique : numéro, structure, statut et dates seulement', function () {
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['amount_xof' => 15000, 'number' => 'C-77']);
    $result = CardVerification::find($card->qr_token);

    expect(array_keys($result))->toBe(['number', 'organization_name', 'status', 'is_valid', 'issued_at', 'expires_at'])
        ->and($result)->number->toBe('C-77')->organization_name->toBe($this->organization->legal_name)->is_valid->toBeTrue();

    $card->forceFill(['status' => ShipperCardStatus::Suspended])->save();
    expect(CardVerification::find($card->qr_token))->is_valid->toBeFalse()->status->toBe(ShipperCardStatus::Suspended);

    $card->forceFill(['status' => ShipperCardStatus::Expiring, 'expires_at' => now()->subMinute()])->save();
    expect(CardVerification::find($card->qr_token)['is_valid'])->toBeFalse();
    $card->forceFill(['status' => ShipperCardStatus::Expired])->save();
    expect(CardVerification::find($card->qr_token)['is_valid'])->toBeFalse()
        ->and(CardVerification::find('inconnu'))->toBeNull();
});

test('notifications : type shipper_card, texte du rappel selon les jours restants', function () {
    $card = cardAt(ShipperCardStatus::Expiring, $this->organization, ['number' => 'C-77', 'expires_at' => '2027-01-17 23:59:59']);
    $reminder = new ShipperCardRenewalDue($card, 7, 7);

    expect($reminder->toArray($this->owner))->toMatchArray(['type' => 'shipper_card', 'uuid' => $card->uuid, 'event' => 'reminder', 'days' => 7])
        ->and($reminder->toArray($this->owner)['body'])->toBe('Votre carte du chargeur C-77 expire dans 7 jours (17/01/2027). Demandez son renouvellement.')
        ->and($reminder->toPush($this->owner)->data)->toBe(['type' => 'shipper_card', 'uuid' => $card->uuid, 'event' => 'reminder', 'days' => '7'])
        ->and((new ShipperCardRenewalDue($card, 7, 1))->toArray($this->owner)['body'])->toContain('expire demain');

    $suspended = new ShipperCardUpdated($card, 'suspended', 'Motif');
    expect($suspended->toPush($this->owner)->data)->toBe(['type' => 'shipper_card', 'uuid' => $card->uuid, 'event' => 'suspended'])
        ->and($suspended->toMail($this->owner)->actionUrl)->toEndWith('/espace/carte')
        ->and($suspended->toArray($this->owner))->toMatchArray(['title' => 'Carte du chargeur suspendue', 'reason' => 'Motif']);
});

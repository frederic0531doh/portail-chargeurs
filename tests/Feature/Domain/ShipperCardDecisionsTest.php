<?php

use App\Actions\Payment\RecordPaymentEvent;
use App\Actions\Payment\StartPayment;
use App\Actions\ShipperCard\CloseShipperCardRenewal;
use App\Actions\ShipperCard\IssueShipperCardAtCounter;
use App\Actions\ShipperCard\ReactivateShipperCard;
use App\Actions\ShipperCard\RefuseShipperCardRequest;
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
use App\Notifications\ShipperCard\ShipperCardToReview;
use App\Notifications\ShipperCard\ShipperCardUpdated;
use App\Services\Payment\PaymentEvent;
use App\Support\ShipperCard\CardAbilities;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Refus, émission au guichet, clôture d'un renouvellement, recherche par numéro (compléments du 2026-12-23). */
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
    $this->startPayment = fn (ShipperCard $card): Payment => app(StartPayment::class)->handle($card, $this->owner, (string) Str::uuid());
    $this->pay = function (ShipperCard $card): Payment {
        $payment = ($this->startPayment)($card);

        return app(RecordPaymentEvent::class)->handle('fake', new PaymentEvent($payment->provider_reference, PaymentStatus::Paid, $payment->amount_xof));
    };
});

// --- 1. Refus d'une première demande ---

test('refus d’une demande : motif au chargeur, historique, journal sans motif, paiement en attente annulé', function () {
    config(['portail.settings.shipper_card.fee_xof' => 15000]);
    $card = app(RequestShipperCard::class)->handle($this->organization, $this->owner);
    $pending = ($this->startPayment)($card);
    $refuse = app(RefuseShipperCardRequest::class);

    expect(fn () => $refuse->handle($card, $this->officer, '   '))->toThrow(ValidationException::class)
        ->and(fn () => $refuse->handle($card, $this->officer, str_repeat('a', 501)))->toThrow(ValidationException::class);

    $refuse->handle($card, $this->officer, 'Pièces de la structure incomplètes');

    expect($card->fresh())->status->toBe(ShipperCardStatus::Refused)->refusal_reason->toBe('Pièces de la structure incomplètes')
        ->requested_at->toBeNull()->number->toBeNull()->qr_token->toBeNull()
        ->and($card->fresh()->amountDue())->toBeNull()
        ->and($card->statusHistories()->first()->only(['from', 'to', 'comment', 'user_id']))
        ->toBe(['from' => 'pending', 'to' => 'refused', 'comment' => 'Pièces de la structure incomplètes', 'user_id' => $this->officer->id])
        ->and(ActivityLog::query()->where('action', 'shipper_card.refused')->sole()->changes)->toBe(['from' => 'pending', 'to' => 'refused'])
        ->and($pending->fresh()->status)->toBe(PaymentStatus::Cancelled);
    Notification::assertSentTo([$this->owner, $this->manager], ShipperCardUpdated::class,
        fn (ShipperCardUpdated $notification) => $notification->change === 'refused' && $notification->reason === 'Pièces de la structure incomplètes');
    Notification::assertNotSentTo($this->member, ShipperCardUpdated::class);

    $message = new ShipperCardUpdated($card->fresh(), 'refused', 'Motif');
    expect($message->toArray($this->owner))->toMatchArray(['event' => 'refused', 'title' => 'Demande de carte refusée', 'reason' => 'Motif'])
        ->and($message->toPush($this->owner)->data)->toBe(['type' => 'shipper_card', 'uuid' => $card->uuid, 'event' => 'refused'])
        ->and(($this->refusal)(fn () => $refuse->handle($card, $this->officer, 'Encore')))->toBe('shipper_card.invalid_transition');
});

test('refus : réservé aux agents des comptes et au super administrateur, jamais après le paiement', function () {
    config(['portail.settings.shipper_card.fee_xof' => 15000]);
    $card = app(RequestShipperCard::class)->handle($this->organization, $this->owner);
    $refuse = app(RefuseShipperCardRequest::class);

    foreach ([$this->owner, User::factory()->staff(StaffRole::DutOfficer)->create()] as $user) {
        expect(fn () => $refuse->handle($card, $user, 'Motif'))->toThrow(AuthorizationException::class);
    }

    ($this->pay)($card);
    expect(($this->refusal)(fn () => $refuse->handle($card, User::factory()->staff(StaffRole::SuperAdmin)->create(), 'Motif')))->toBe('payment.already_paid')
        ->and($card->fresh()->status)->toBe(ShipperCardStatus::Pending);

    $active = cardAt(ShipperCardStatus::Active, Organization::factory()->verified()->create());
    expect(($this->refusal)(fn () => $refuse->handle($active, $this->officer, 'Motif')))->toBe('shipper_card.invalid_transition');

    $other = cardAt(ShipperCardStatus::Pending, Organization::factory()->verified()->create());
    $refuse->handle($other, User::factory()->staff(StaffRole::SuperAdmin)->create(), 'Motif');
    expect($other->fresh()->status)->toBe(ShipperCardStatus::Refused);
});

test('après un refus, la structure redemande sa carte sur la même ligne', function () {
    $card = app(RequestShipperCard::class)->handle($this->organization, $this->owner);
    app(RefuseShipperCardRequest::class)->handle($card, $this->officer, 'Motif');
    $this->travel(1)->days();

    expect(fn () => app(RequestShipperCard::class)->handle($this->organization, $this->member))->toThrow(AuthorizationException::class);
    $again = app(RequestShipperCard::class)->handle($this->organization, $this->manager);

    expect($again->is($card))->toBeTrue()
        ->and($again)->status->toBe(ShipperCardStatus::Pending)->refusal_reason->toBeNull()
        ->and($again->requested_at->toDateTimeString())->toBe('2027-01-11 09:00:00')
        ->and(ShipperCard::query()->count())->toBe(1)
        ->and($card->statusHistories()->first()->only(['from', 'to']))->toBe(['from' => 'refused', 'to' => 'pending'])
        ->and(ActivityLog::query()->where('action', 'shipper_card.requested')->count())->toBe(2);
    Notification::assertSentToTimes($this->officer, ShipperCardToReview::class, 2);

    expect(($this->refusal)(fn () => app(RequestShipperCard::class)->handle($this->organization, $this->owner)))->toBe('shipper_card.already_exists');
});

// --- 2. Émission au guichet ---

test('émission au guichet : carte créée et émise, journal « guichet », notifications et PDF', function () {
    $counter = app(IssueShipperCardAtCounter::class);

    expect(fn () => $counter->handle($this->organization, $this->officer, '', '2028-01-09'))->toThrow(ValidationException::class)
        ->and(fn () => $counter->handle($this->organization, $this->officer, 'G-1'))->toThrow(ValidationException::class)
        ->and(ShipperCard::query()->count())->toBe(0);

    $card = $counter->handle($this->organization, $this->officer, ' G-2027  001 ', '2028-01-09');

    expect($card->fresh())->status->toBe(ShipperCardStatus::Active)->number->toBe('G-2027 001')->requested_at->toBeNull()->amount_xof->toBeNull()
        ->qr_token->toHaveLength(40)->pdf_path->toStartWith("shipper-cards/{$card->uuid}/")
        ->and($card->fresh()->expires_at->toDateString())->toBe('2028-01-09')
        ->and($card->statusHistories()->sole()->only(['from', 'to', 'user_id']))->toBe(['from' => 'pending', 'to' => 'active', 'user_id' => $this->officer->id])
        ->and(ActivityLog::query()->where('action', 'shipper_card.issued')->sole()->changes)->toBe(['number' => 'G-2027 001', 'expires_at' => '2028-01-09', 'via' => 'counter'])
        ->and(ActivityLog::query()->where('action', 'shipper_card.requested')->exists())->toBeFalse();
    Notification::assertSentTo([$this->owner, $this->manager], ShipperCardUpdated::class, fn ($notification) => $notification->change === 'issued');
    Notification::assertNothingSentTo($this->officer);

    expect(($this->refusal)(fn () => $counter->handle($this->organization, $this->officer, 'G-2', '2028-01-09')))->toBe('shipper_card.already_exists');
});

test('émission au guichet : structure vérifiée et sans carte, agents des comptes seulement', function () {
    $counter = app(IssueShipperCardAtCounter::class);

    foreach ([$this->owner, User::factory()->staff(StaffRole::DutOfficer)->create()] as $user) {
        expect(fn () => $counter->handle($this->organization, $user, 'G-1', '2028-01-09'))->toThrow(AuthorizationException::class);
    }

    expect(($this->refusal)(fn () => $counter->handle(Organization::factory()->create(), $this->officer, 'G-1', '2028-01-09')))->toBe('shipper_card.organization_not_verified');

    foreach ([ShipperCardStatus::Pending, ShipperCardStatus::Expired, ShipperCardStatus::Suspended] as $status) {
        $organization = Organization::factory()->verified()->create();
        cardAt($status, $organization);
        expect(($this->refusal)(fn () => $counter->handle($organization, $this->officer, 'G-'.$status->value, '2028-01-09')))->toBe('shipper_card.already_exists');
    }

    cardAt(ShipperCardStatus::Active, Organization::factory()->verified()->create(), ['number' => 'PRIS']);
    expect(fn () => $counter->handle($this->organization, $this->officer, 'PRIS', '2028-01-09'))->toThrow(ValidationException::class)
        ->and(ShipperCard::query()->count())->toBe(4);

    $counter->handle($this->organization, User::factory()->staff(StaffRole::SuperAdmin)->create(), 'G-9', '2028-01-09');
    expect($this->organization->shipperCards()->sole()->status)->toBe(ShipperCardStatus::Active);
});

test('émission au guichet d’une structure dont la demande a été refusée : même ligne', function () {
    config(['portail.settings.shipper_card.validity_months' => 12]);
    $card = cardAt(ShipperCardStatus::Pending, $this->organization);
    app(RefuseShipperCardRequest::class)->handle($card, $this->officer, 'Motif');

    app(IssueShipperCardAtCounter::class)->handle($this->organization, $this->officer, 'G-1');

    expect($card->fresh())->status->toBe(ShipperCardStatus::Active)->refusal_reason->toBeNull()
        ->and($card->fresh()->expires_at->toDateString())->toBe('2028-01-10')
        ->and($card->statusHistories()->first()->only(['from', 'to']))->toBe(['from' => 'refused', 'to' => 'active'])
        ->and(ShipperCard::query()->count())->toBe(1);
});

// --- 3. Lien de l'e-mail aux agents ---

test('l’e-mail « carte à traiter » mène à la fiche de la carte', function () {
    $card = app(RequestShipperCard::class)->handle($this->organization, $this->owner);

    Notification::assertSentTo($this->officer, ShipperCardToReview::class, function (ShipperCardToReview $notification) use ($card) {
        expect($notification->toMail($this->officer)->actionUrl)->toBe(route('admin.cards.show', $card))->toEndWith("/admin/cartes/{$card->uuid}");

        return true;
    });
});

// --- 4. Renouvellement demandé : suspension et clôture ---

test('la suspension clôt un renouvellement demandé non payé', function () {
    config(['portail.settings.shipper_card.fee_xof' => 15000]);
    $card = cardAt(ShipperCardStatus::Active, $this->organization);
    app(RequestShipperCardRenewal::class)->handle($card, $this->owner);
    $pending = ($this->startPayment)($card->fresh());

    app(SuspendShipperCard::class)->handle($card, $this->officer, 'Contrôle en cours');

    expect($card->fresh())->status->toBe(ShipperCardStatus::Suspended)->requested_at->toBeNull()
        ->and($pending->fresh()->status)->toBe(PaymentStatus::Cancelled)
        ->and(ActivityLog::query()->where('action', 'shipper_card.renewal_closed')->sole()->changes)->toBe(['cause' => 'suspended']);
    Notification::assertSentTo($this->owner, ShipperCardUpdated::class, function (ShipperCardUpdated $notification) {
        return $notification->change === 'suspended' && $notification->requestClosed
            && str_ends_with($notification->toArray($this->owner)['body'], 'Votre demande de renouvellement en cours est close.')
            && in_array('Votre demande de renouvellement en cours est close.', $notification->toMail($this->owner)->introLines, true);
    });

    // Réactivée, la carte se renouvelle sur une nouvelle demande.
    app(ReactivateShipperCard::class)->handle($card, $this->officer);
    expect(CardAbilities::canRequestRenewal($this->owner, $card->fresh()))->toBeTrue();
});

test('la suspension laisse ouvert un renouvellement payé, conclu après la réactivation sans nouveau paiement', function () {
    config(['portail.settings.shipper_card.fee_xof' => 15000]);
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['expires_at' => '2027-12-31 23:59:59']);
    app(RequestShipperCardRenewal::class)->handle($card, $this->owner);
    ($this->pay)($card->fresh());

    app(SuspendShipperCard::class)->handle($card, $this->officer, 'Contrôle en cours');
    expect($card->fresh())->hasOpenRequest()->toBeTrue()->hasConfirmedPayment()->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'shipper_card.renewal_closed')->exists())->toBeFalse()
        ->and(($this->refusal)(fn () => app(CloseShipperCardRenewal::class)->handle($card, $this->officer, 'Motif')))->toBe('payment.already_paid');
    Notification::assertSentTo($this->owner, ShipperCardUpdated::class, fn ($notification) => $notification->change === 'suspended' && ! $notification->requestClosed);

    app(ReactivateShipperCard::class)->handle($card, $this->officer);
    app(RenewShipperCard::class)->handle($card, $this->officer, '2028-12-31');
    expect($card->fresh())->status->toBe(ShipperCardStatus::Active)->requested_at->toBeNull()
        ->and(Payment::query()->where('status', PaymentStatus::Paid)->count())->toBe(1);
});

test('clôture d’un renouvellement demandé par l’agent : motif au chargeur, statut inchangé', function () {
    config(['portail.settings.shipper_card.fee_xof' => 15000]);
    $card = cardAt(ShipperCardStatus::Expiring, $this->organization, ['expires_at' => '2027-02-01 23:59:59']);
    $close = app(CloseShipperCardRenewal::class);

    expect(($this->refusal)(fn () => $close->handle($card, $this->officer, 'Motif')))->toBe('shipper_card.no_open_request');
    app(RequestShipperCardRenewal::class)->handle($card, $this->owner);
    $pending = ($this->startPayment)($card->fresh());

    foreach ([$this->owner, User::factory()->staff(StaffRole::DutOfficer)->create()] as $user) {
        expect(fn () => $close->handle($card, $user, 'Motif'))->toThrow(AuthorizationException::class);
    }

    expect(fn () => $close->handle($card, $this->officer, ''))->toThrow(ValidationException::class);
    $close->handle($card, $this->officer, 'Doublon d’une demande au guichet');

    expect($card->fresh())->status->toBe(ShipperCardStatus::Expiring)->requested_at->toBeNull()->refusal_reason->toBe('Doublon d’une demande au guichet')
        ->and($pending->fresh()->status)->toBe(PaymentStatus::Cancelled)
        ->and(ActivityLog::query()->where('action', 'shipper_card.renewal_closed')->sole()->only(['changes', 'user_id']))
        ->toBe(['changes' => ['cause' => 'agent'], 'user_id' => $this->officer->id]);
    Notification::assertSentTo([$this->owner, $this->manager], ShipperCardUpdated::class,
        fn ($notification) => $notification->change === 'renewal_closed' && $notification->reason === 'Doublon d’une demande au guichet'
            && $notification->toArray($this->owner)['title'] === 'Demande de renouvellement close');

    // Nouvelle demande possible ; le motif précédent s'efface.
    app(RequestShipperCardRenewal::class)->handle($card, $this->owner);
    expect($card->fresh())->hasOpenRequest()->toBeTrue()->refusal_reason->toBeNull();

    $suspended = cardAt(ShipperCardStatus::Suspended, Organization::factory()->verified()->create(), ['requested_at' => now()]);
    app(CloseShipperCardRenewal::class)->handle($suspended, User::factory()->staff(StaffRole::SuperAdmin)->create(), 'Motif');
    expect($suspended->fresh())->status->toBe(ShipperCardStatus::Suspended)->requested_at->toBeNull()
        ->and(($this->refusal)(fn () => $close->handle(cardAt(ShipperCardStatus::Pending, Organization::factory()->verified()->create()), $this->officer, 'Motif')))
        ->toBe('shipper_card.no_open_request');
});

// --- 5. Recherche par numéro ---

test('recherche par numéro : cartes émises, terme partiel, caractères joker ignorés', function () {
    $card = cardAt(ShipperCardStatus::Active, $this->organization, ['number' => 'OIC-2027-0042']);
    cardAt(ShipperCardStatus::Suspended, Organization::factory()->verified()->create(), ['number' => 'OIC-2027-0043']);
    cardAt(ShipperCardStatus::Pending, Organization::factory()->verified()->create());

    expect(ShipperCard::query()->searchNumber('2027-0042')->pluck('id')->all())->toBe([$card->id])
        ->and(ShipperCard::query()->searchNumber('oic-2027')->count())->toBe(2)
        ->and(ShipperCard::query()->searchNumber('%')->count())->toBe(0)
        ->and(ShipperCard::query()->searchNumber('  ')->count())->toBe(0)
        ->and(ShipperCard::query()->searchNumber('0_42')->pluck('id')->all())->toBe([$card->id])
        ->and($card->reference)->toBe('OIC-2027-0042');
});

<?php

use App\Actions\Field\AddWarehouseLot;
use App\Actions\Field\AssignFieldRequest;
use App\Actions\Field\CancelFieldRequest;
use App\Actions\Field\CheckInTruck;
use App\Actions\Field\CheckOutTruck;
use App\Actions\Field\CompleteFieldRequest;
use App\Actions\Field\ConfirmFieldRequest;
use App\Actions\Field\CreateFieldRequest;
use App\Actions\Field\FinishEscortMission;
use App\Actions\Field\RejectFieldRequest;
use App\Actions\Field\ReleaseWarehouseLot;
use App\Actions\Field\SaveParking;
use App\Actions\Field\StartEscortMission;
use App\Actions\Field\SubmitFieldRequest;
use App\Actions\Field\TakeFieldRequest;
use App\Actions\Field\UpdateEscortMission;
use App\Actions\Field\UpdateFieldRequest;
use App\Actions\Payment\RecordPaymentEvent;
use App\Actions\Payment\StartPayment;
use App\Enums\ConvoyStatus;
use App\Enums\DutStatus;
use App\Enums\EscortMissionStatus;
use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Enums\OrganizationRole;
use App\Enums\PaymentStatus;
use App\Enums\StaffRole;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\ActivityLog;
use App\Models\Convoy;
use App\Models\FieldRequest;
use App\Models\Organization;
use App\Models\Parking;
use App\Models\User;
use App\Notifications\Field\FieldRequestToReview;
use App\Notifications\Field\FieldRequestUpdated;
use App\Notifications\Freight\FreightUpdated;
use App\Services\Payment\PaymentEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->member = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    $this->officer = User::factory()->staff(StaffRole::FieldOfficer)->create();
    $this->parking = Parking::factory()->create(['capacity' => 1]);
});

/** Code d'une erreur métier levée par `$run`. */
function refusalCode(Closure $run): string
{
    try {
        $run();
    } catch (ActionRefused|InvalidTransition $e) {
        return $e->errorCode;
    }

    return 'aucune erreur';
}

test('parc : brouillon, envoi, instruction, entrée et sortie des camions, réalisation', function () {
    Notification::fake();
    $request = app(CreateFieldRequest::class)->handle($this->organization, $this->member, FieldRequestType::Parking, [
        'requested_for' => now()->addDays(2)->format('Y-m-d').'T07:30',
        'details' => ['parking_uuid' => strtoupper($this->parking->uuid), 'trucks_count' => '2', 'plates' => ' 1234 ab 01, 5678 cd 01 ', 'goods' => 'ignoré'],
        'status' => 'confirmed', 'amount_xof' => 1,
    ]);
    expect($request)->status->toBe(FieldRequestStatus::Draft)->reference->toStartWith('PARC-')->amount_xof->toBeNull()
        ->and($request->details)->toBe(['parking_id' => $this->parking->id, 'trucks_count' => 2, 'plates' => ['1234 AB 01', '5678 CD 01']])
        ->and($request->requested_for->toDateTimeString())->toBe(now()->addDays(2)->format('Y-m-d').' 07:30:00');

    app(UpdateFieldRequest::class)->handle($request, $this->member, ['details' => ['plates' => null]]);
    expect($request->fresh()->details)->toBe(['parking_id' => $this->parking->id, 'trucks_count' => 2])
        ->and(ActivityLog::query()->where('action', 'field_request.updated')->sole()->changes)->toBe(['fields' => ['details.plates']]);

    expect(fn () => app(SubmitFieldRequest::class)->handle($request, $this->member))->toThrow(AuthorizationException::class);
    app(SubmitFieldRequest::class)->handle($request, $this->owner);
    Notification::assertSentTo($this->officer, FieldRequestToReview::class);

    app(TakeFieldRequest::class)->handle($request, $this->officer);
    app(ConfirmFieldRequest::class)->handle($request, $this->officer, 15000);
    expect($request->fresh())->status->toBe(FieldRequestStatus::Confirmed)->assigned_to->toBe($this->officer->id)->amount_xof->toBe(15000)
        ->and($request->fresh()->amountDue())->toBe(15000);
    Notification::assertSentTo($this->member, FieldRequestUpdated::class, fn ($notification) => $notification->status === FieldRequestStatus::Confirmed);
    Notification::assertNotSentTo($this->owner, FieldRequestUpdated::class);

    $stay = app(CheckInTruck::class)->handle($this->parking, $this->officer, ' 1234 ab 01', $request);
    expect($this->parking->fresh()->occupied)->toBe(1)
        ->and(refusalCode(fn () => app(CheckInTruck::class)->handle($this->parking, $this->officer, '9999 ZZ 01')))->toBe('parking.full')
        ->and(refusalCode(fn () => app(CompleteFieldRequest::class)->handle($request, $this->officer)))->toBe('field_request.trucks_inside')
        ->and(refusalCode(fn () => app(CancelFieldRequest::class)->handle($request, $this->owner)))->toBe('field_request.started');

    $other = Parking::factory()->create();
    expect(refusalCode(fn () => app(CheckInTruck::class)->handle($other, $this->officer, '1234 AB 01')))->toBe('parking.already_inside');
    expect(fn () => app(CheckInTruck::class)->handle($other, $this->officer, '5678 CD 01', $request))->toThrow(ValidationException::class);

    app(CheckOutTruck::class)->handle($stay, $this->officer);
    expect($this->parking->fresh()->occupied)->toBe(0)->and($stay->fresh()->checked_out_by)->toBe($this->officer->id)
        ->and(refusalCode(fn () => app(CheckOutTruck::class)->handle($stay, $this->officer)))->toBe('parking.already_out');

    app(CompleteFieldRequest::class)->handle($request, $this->officer);
    expect($request->fresh()->status)->toBe(FieldRequestStatus::Done);

    $logs = ActivityLog::query()->get();
    expect($logs->pluck('action')->all())->toContain('field_request.created', 'field_request.submitted', 'field_request.fee_set', 'parking.truck_checked_in', 'parking.truck_checked_out', 'field_request.done')
        ->and($logs->toJson())->not->toContain('1234')->not->toContain('5678');
});

test('l’envoi contrôle les champs exigés, la date, les immatriculations et les liens', function () {
    $request = app(CreateFieldRequest::class)->handle($this->organization, $this->owner, FieldRequestType::Parking, [
        'requested_for' => now()->subDay()->format('Y-m-d'),
        'details' => ['plates' => ['AA 11', 'BB 22'], 'trucks_count' => 1],
    ]);

    try {
        app(SubmitFieldRequest::class)->handle($request, $this->owner);
        $this->fail('Envoi accepté');
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toEqualCanonicalizing(['requested_for', 'details.parking_uuid', 'details.plates']);
    }

    expect(fn () => app(UpdateFieldRequest::class)->handle($request, $this->owner, ['details' => ['parking_uuid' => (string) Str::uuid()]]))->toThrow(ValidationException::class)
        ->and(fn () => app(UpdateFieldRequest::class)->handle($request, $this->owner, ['details' => ['plates' => ['AA 11', 'AA 11']]]))->toThrow(ValidationException::class)
        ->and(fn () => app(CreateFieldRequest::class)->handle($this->organization, $this->owner, FieldRequestType::Escort, ['details' => ['convoy_uuid' => Convoy::factory()->create()->uuid]]))->toThrow(ValidationException::class);

    app(UpdateFieldRequest::class)->handle($request, $this->owner, fieldInput(FieldRequestType::Parking, ['plates' => ['AA 11']]));
    $this->parking->update(['is_active' => false]);

    try {
        app(SubmitFieldRequest::class)->handle($request, $this->owner);
        $this->fail('Envoi accepté');
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toBe(['details.parking_uuid']);
    }

    $this->parking->update(['is_active' => true]);
    app(SubmitFieldRequest::class)->handle($request, $this->owner);
    expect(refusalCode(fn () => app(SubmitFieldRequest::class)->handle($request, $this->owner)))->toBe('field_request.invalid_transition')
        ->and(refusalCode(fn () => app(UpdateFieldRequest::class)->handle($request, $this->owner, ['details' => ['trucks_count' => 3]])))->toBe('field_request.not_editable');
});

test('escorte : la confirmation crée la mission et lie le convoi ; la fin de la mission réalise la demande', function () {
    $convoy = Convoy::factory()->for($this->organization)->create();
    $request = app(CreateFieldRequest::class)->handle($this->organization, $this->owner, FieldRequestType::Escort, fieldInput(FieldRequestType::Escort, ['convoy_uuid' => $convoy->uuid]));
    app(SubmitFieldRequest::class)->handle($request, $this->owner);

    // Un convoi n'a qu'une demande d'escorte ouverte.
    expect(fn () => app(CreateFieldRequest::class)->handle($this->organization, $this->owner, FieldRequestType::Escort, ['details' => ['convoy_uuid' => $convoy->uuid]]))
        ->toThrow(ValidationException::class);

    app(TakeFieldRequest::class)->handle($request, $this->officer);
    app(ConfirmFieldRequest::class)->handle($request, $this->officer, teamLabel: ' Équipe A ');
    $mission = $request->escortMission()->sole();
    expect($mission)->status->toBe(EscortMissionStatus::Planned)->team_label->toBe('Équipe A')->route->toBe(['Abidjan', 'Bouaké'])
        ->and($mission->departure_at->eq($request->fresh()->requested_for))->toBeTrue()
        ->and($convoy->fresh())->escorted->toBeTrue()->escort_request_id->toBe($request->id)
        ->and($request->fresh()->amountDue())->toBeNull();

    app(UpdateEscortMission::class)->handle($mission, $this->officer, ['team_label' => 'Équipe B', 'status' => 'done']);
    expect($mission->fresh())->team_label->toBe('Équipe B')->status->toBe(EscortMissionStatus::Planned)
        ->and(refusalCode(fn () => app(CompleteFieldRequest::class)->handle($request, $this->officer)))->toBe('field_request.mission_not_done')
        ->and(refusalCode(fn () => app(FinishEscortMission::class)->handle($mission, $this->officer)))->toBe('field_request.invalid_transition');

    app(StartEscortMission::class)->handle($mission, $this->officer);
    expect(refusalCode(fn () => app(CancelFieldRequest::class)->handle($request, $this->owner)))->toBe('field_request.started');
    app(FinishEscortMission::class)->handle($mission, $this->officer, 'Rapport de mission');
    expect($mission->fresh())->status->toBe(EscortMissionStatus::Done)->report->toBe('Rapport de mission')
        ->and($request->fresh()->status)->toBe(FieldRequestStatus::Done)
        ->and(refusalCode(fn () => app(UpdateEscortMission::class)->handle($mission, $this->officer, ['team_label' => 'C'])))->toBe('field_request.not_confirmed');
});

test('escorte annulée : mission annulée, convoi sans escorte', function () {
    $convoy = Convoy::factory()->for($this->organization)->create();
    $request = fieldRequestAt(FieldRequestStatus::InReview, $this->organization, FieldRequestType::Escort, ['convoy_id' => $convoy->id]);
    app(ConfirmFieldRequest::class)->handle($request, $this->officer);

    app(CancelFieldRequest::class)->handle($request, $this->owner);
    expect($request->fresh()->status)->toBe(FieldRequestStatus::Cancelled)
        ->and($request->escortMission()->sole()->status)->toBe(EscortMissionStatus::Cancelled)
        ->and($convoy->fresh())->escorted->toBeFalse()->escort_request_id->toBeNull();
});

test('entrepôt : lots, sorties fractionnées sans dépasser le lot, réalisation', function () {
    $request = fieldRequestAt(FieldRequestStatus::Submitted, $this->organization, FieldRequestType::BondedWarehouse);
    expect(refusalCode(fn () => app(AddWarehouseLot::class)->handle($request, $this->officer, ['description' => 'Lot 1'])))->toBe('field_request.not_confirmed');

    app(TakeFieldRequest::class)->handle($request, $this->officer);
    app(ConfirmFieldRequest::class)->handle($request, $this->officer);
    $lot = app(AddWarehouseLot::class)->handle($request, $this->officer, ['description' => 'Lot 1', 'weight_t' => 10]);
    app(ReleaseWarehouseLot::class)->handle($lot, $this->officer, ['weight_t' => 4, 'reference' => 'SORTIE-1']);
    expect($lot->fresh())->released_at->toBeNull()->release_batches->toHaveCount(1)
        ->and(fn () => app(ReleaseWarehouseLot::class)->handle($lot, $this->officer, ['weight_t' => 7]))->toThrow(ValidationException::class)
        ->and(refusalCode(fn () => app(CompleteFieldRequest::class)->handle($request, $this->officer)))->toBe('field_request.lots_in_stock');

    app(ReleaseWarehouseLot::class)->handle($lot, $this->officer, ['weight_t' => 6]);
    expect($lot->fresh())->released_at->not->toBeNull()->and($lot->fresh()->releasedTotal('weight_t'))->toBe(10.0)
        ->and(refusalCode(fn () => app(ReleaseWarehouseLot::class)->handle($lot, $this->officer, ['final' => true])))->toBe('warehouse_lot.released');

    app(CompleteFieldRequest::class)->handle($request, $this->officer);
    expect($request->fresh()->status)->toBe(FieldRequestStatus::Done)
        ->and(ActivityLog::query()->where('action', 'warehouse_lot.batch_released')->pluck('changes')->all())->toBe([['batch' => 1, 'final' => false], ['batch' => 2, 'final' => true]]);
});

test('transit : refus avec motif, notifié au créateur, ou aux responsables s’il a quitté la structure', function () {
    Notification::fake();
    $request = fieldRequestAt(FieldRequestStatus::InReview, $this->organization, FieldRequestType::Transit, ['created_by' => $this->member->id]);
    expect(fn () => app(RejectFieldRequest::class)->handle($request, $this->officer, '  '))->toThrow(ValidationException::class);

    $this->member->organizations()->detach($this->organization);
    app(RejectFieldRequest::class)->handle($request, $this->officer, 'Déclaration introuvable');
    expect($request->fresh())->status->toBe(FieldRequestStatus::Rejected)->rejection_reason->toBe('Déclaration introuvable');
    Notification::assertSentTo($this->owner, FieldRequestUpdated::class, fn ($notification) => $notification->reason === 'Déclaration introuvable'
        && $notification->toPush($this->owner)->data === ['type' => 'field_request', 'uuid' => $request->uuid, 'status' => 'rejected']);
});

test('annulation : avant le jour souhaité, jamais après un paiement confirmé ; paiements en attente annulés', function () {
    $late = fieldRequestAt(FieldRequestStatus::Submitted, $this->organization, data: ['requested_for' => now()->setTime(23, 0)]);
    expect(refusalCode(fn () => app(CancelFieldRequest::class)->handle($late, $this->owner)))->toBe('field_request.past_due');
    $draft = fieldRequestAt(FieldRequestStatus::Draft, $this->organization, data: ['requested_for' => now()->subWeek()]);
    expect(app(CancelFieldRequest::class)->handle($draft, $this->member)->status)->toBe(FieldRequestStatus::Cancelled)
        ->and(fn () => app(CancelFieldRequest::class)->handle(fieldRequestAt(FieldRequestStatus::Submitted, $this->organization), $this->member))->toThrow(AuthorizationException::class);

    $request = fieldRequestAt(FieldRequestStatus::Confirmed, $this->organization, data: ['amount_xof' => 5000]);
    $pending = app(StartPayment::class)->handle($request, $this->owner, (string) Str::uuid());
    $paid = fieldRequestAt(FieldRequestStatus::Confirmed, $this->organization, data: ['amount_xof' => 5000]);
    $payment = app(StartPayment::class)->handle($paid, $this->owner, (string) Str::uuid());
    app(RecordPaymentEvent::class)->handle($payment->provider, new PaymentEvent($payment->provider_reference, PaymentStatus::Paid, 5000));

    expect($paid->fresh()->status)->toBe(FieldRequestStatus::Confirmed)
        ->and(refusalCode(fn () => app(CancelFieldRequest::class)->handle($paid, $this->owner)))->toBe('payment.already_paid');

    app(CancelFieldRequest::class)->handle($request, $this->owner);
    expect($pending->fresh()->status)->toBe(PaymentStatus::Cancelled)->and($request->fresh()->amountDue())->toBeNull();
});

test('agents : seul le rôle terrain instruit ; un dossier se confie à un agent de terrain', function () {
    $request = fieldRequestAt(FieldRequestStatus::Submitted, $this->organization);
    $bscOfficer = User::factory()->staff(StaffRole::BscOfficer)->create();
    $colleague = User::factory()->staff(StaffRole::FieldOfficer)->create();

    expect(fn () => app(TakeFieldRequest::class)->handle($request, $bscOfficer))->toThrow(AuthorizationException::class)
        ->and(fn () => app(TakeFieldRequest::class)->handle($request, $this->owner))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AssignFieldRequest::class)->handle($request, $this->officer, $bscOfficer))->toThrow(ValidationException::class)
        ->and(fn () => app(SaveParking::class)->handle(null, $bscOfficer, ['name' => 'X', 'site' => 'abidjan_port']))->toThrow(AuthorizationException::class);

    app(AssignFieldRequest::class)->handle($request, $this->officer, $colleague);
    expect($request->fresh()->assigned_to)->toBe($colleague->id)
        ->and(refusalCode(fn () => app(ConfirmFieldRequest::class)->handle($request, $this->officer)))->toBe('field_request.invalid_transition')
        ->and(refusalCode(fn () => app(AssignFieldRequest::class)->handle(fieldRequestAt(FieldRequestStatus::Done, $this->organization), $this->officer, $colleague)))->toBe('field_request.not_assignable');

    $parking = app(SaveParking::class)->handle(null, $this->officer, ['name' => 'Parc nord', 'site' => 'san_pedro_port', 'occupied' => 50]);
    expect($parking)->capacity->toBeNull()->occupied->toBe(0)->and($parking->availableSpaces())->toBeNull();
    app(SaveParking::class)->handle($parking, $this->officer, ['name' => 'Parc nord', 'site' => 'san_pedro_port', 'capacity' => 30]);
    expect(ActivityLog::query()->where('action', 'parking.updated')->sole()->changes)->toBe(['fields' => ['capacity']]);
});

test('le DUT associé à une réservation est un DUT émis de la structure', function () {
    $issued = dutAt(DutStatus::Issued, $this->organization);
    $draft = dutAt(DutStatus::Draft, $this->organization);
    $request = app(CreateFieldRequest::class)->handle($this->organization, $this->owner, FieldRequestType::Parking, ['details' => ['dut_uuid' => $issued->uuid]]);
    expect($request->dut_document_id)->toBe($issued->id)
        ->and(fn () => app(UpdateFieldRequest::class)->handle($request, $this->owner, ['details' => ['dut_uuid' => $draft->uuid]]))->toThrow(ValidationException::class);

    $convoy = Convoy::factory()->for($this->organization)->create();
    $convoy->forceFill(['status' => ConvoyStatus::EnRoute])->save();
    expect(fn () => app(CreateFieldRequest::class)->handle($this->organization, $this->owner, FieldRequestType::Escort, ['details' => ['convoy_uuid' => $convoy->uuid]]))->toThrow(ValidationException::class);
});

test('l’e-mail de la Bourse de Fret mène à l’offre, ou aux publications pour des camions retirés', function () {
    $offer = (new FreightUpdated('proposal_received', 'uuid-offre', 'FRET-2026-00001'))->toMail($this->owner)->render()->toHtml();
    $capacity = (new FreightUpdated('capacity_moderated', 'uuid-camions', 'Bouaké → Abidjan', 'Doublon'))->toMail($this->owner)->render()->toHtml();

    expect($offer)->toContain('/espace/fret/offres/uuid-offre')
        ->and($capacity)->toContain('/espace/fret?onglet=publications')->not->toContain('uuid-camions');
});

test('l’e-mail d’une demande de terrain confirmée ou refusée mène à la fiche de la demande', function (FieldRequestStatus $status, ?string $reason) {
    $request = FieldRequest::factory()->for($this->organization)->create([
        'type' => FieldRequestType::Transit, 'status' => $status, 'reference' => 'TRANS-2026-00001', 'amount_xof' => null,
    ]);
    $notification = new FieldRequestUpdated($request, $status, $reason);

    expect($notification->toMail($this->owner)->render()->toHtml())
        ->toContain('/espace/terrain/demandes/'.$request->uuid)->not->toContain('/espace/terrain/transit')
        ->and($notification->toArray($this->owner))->toMatchArray(['type' => 'field_request', 'uuid' => $request->uuid, 'status' => $status->value])
        ->and($notification->toPush($this->owner)->data)->toBe(['type' => 'field_request', 'uuid' => $request->uuid, 'status' => $status->value]);
})->with([
    'confirmée' => [FieldRequestStatus::Confirmed, null],
    'refusée' => [FieldRequestStatus::Rejected, 'Pièce manquante'],
]);

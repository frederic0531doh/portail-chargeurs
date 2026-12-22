<?php

namespace App\Actions\Field;

use App\Actions\Field\Concerns\LocksField;
use App\Enums\EscortMissionStatus;
use App\Enums\FieldRequestStatus;
use App\Enums\PaymentStatus;
use App\Events\FieldRequestStatusChanged;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\Convoy;
use App\Models\FieldRequest;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * draft, submitted ou confirmed → cancelled (chargeur). Une demande envoyée s'annule avant le jour souhaité, tant que la
 * prestation n'a pas commencé et qu'aucun paiement n'est confirmé. Paiements en attente annulés, mission d'escorte
 * planifiée annulée, convoi sans escorte.
 */
class CancelFieldRequest
{
    use LocksField;

    public function handle(FieldRequest $request, User $user): FieldRequest
    {
        return DB::transaction(function () use ($request, $user) {
            $this->lockAs($user, 'cancel', $request);

            if (! $request->status->canTransitionTo(FieldRequestStatus::Cancelled)) {
                throw new InvalidTransition($request, $request->status, FieldRequestStatus::Cancelled);
            }

            if ($request->status !== FieldRequestStatus::Draft) {
                $this->ensureCancellable($request);
            }

            $request->payments()->where('status', PaymentStatus::Pending)->lockForUpdate()->get()
                ->each(fn (Payment $payment) => $payment->transitionTo(PaymentStatus::Cancelled, $user));

            $mission = $request->escortMission()->lockForUpdate()->first();

            if ($mission?->status === EscortMissionStatus::Planned) {
                $mission->transitionTo(EscortMissionStatus::Cancelled, $user);
            }

            Convoy::query()->where('escort_request_id', $request->getKey())->update(['escorted' => false, 'escort_request_id' => null]);

            $request->transitionTo(FieldRequestStatus::Cancelled, $user);
            FieldRequestStatusChanged::dispatch($request);

            return $request;
        });
    }

    private function ensureCancellable(FieldRequest $request): void
    {
        if ($request->isPastDue()) {
            throw ActionRefused::because('field_request.past_due');
        }

        $started = $request->parkingStays()->whereNull('checked_out_at')->exists()
            || $request->warehouseLots()->exists()
            || $request->escortMission()->whereIn('status', [EscortMissionStatus::InProgress, EscortMissionStatus::Done])->exists();

        if ($started) {
            throw ActionRefused::because('field_request.started');
        }

        if ($request->isPaid()) {
            throw ActionRefused::because('payment.already_paid');
        }
    }
}

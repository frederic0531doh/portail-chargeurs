<?php

namespace App\Listeners;

use App\Enums\BscStatus;
use App\Events\BscFeeCorrected;
use App\Events\BscStatusChanged;
use App\Models\BscRequest;
use App\Notifications\Bsc\BscAmountCorrected;
use App\Notifications\Bsc\BscStatusUpdated;
use Illuminate\Support\Facades\Notification;

/** Complément demandé, paiement attendu, montant corrigé, validé ou refusé : membres actifs de la structure. */
class NotifyBscMembers
{
    private const STATUSES = [BscStatus::Incomplete, BscStatus::AwaitingPayment, BscStatus::Validated, BscStatus::Rejected];

    public function handle(BscStatusChanged $event): void
    {
        if (in_array($event->status, self::STATUSES, true)) {
            $this->send($event->bsc, new BscStatusUpdated($event->bsc->withoutRelations(), $event->status, $event->reason));
        }
    }

    public function handleFeeCorrected(BscFeeCorrected $event): void
    {
        $this->send($event->bsc, new BscAmountCorrected($event->bsc->withoutRelations(), $event->amountXof));
    }

    private function send(BscRequest $bsc, BscStatusUpdated|BscAmountCorrected $notification): void
    {
        Notification::send($bsc->organization->members()->where('is_active', true)->get(), $notification);
    }
}

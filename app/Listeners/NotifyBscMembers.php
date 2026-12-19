<?php

namespace App\Listeners;

use App\Enums\BscStatus;
use App\Events\BscStatusChanged;
use App\Notifications\Bsc\BscStatusUpdated;
use Illuminate\Support\Facades\Notification;

/** Complément demandé, paiement attendu, validé ou refusé : membres actifs de la structure. */
class NotifyBscMembers
{
    private const STATUSES = [BscStatus::Incomplete, BscStatus::AwaitingPayment, BscStatus::Validated, BscStatus::Rejected];

    public function handle(BscStatusChanged $event): void
    {
        if (! in_array($event->status, self::STATUSES, true)) {
            return;
        }

        $members = $event->bsc->organization->members()->where('is_active', true)->get();

        Notification::send($members, new BscStatusUpdated($event->bsc->withoutRelations(), $event->status, $event->reason));
    }
}

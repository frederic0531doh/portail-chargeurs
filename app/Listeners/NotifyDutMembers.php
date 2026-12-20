<?php

namespace App\Listeners;

use App\Enums\DutStatus;
use App\Events\DutStatusChanged;
use App\Notifications\Dut\DutStatusUpdated;
use Illuminate\Support\Facades\Notification;

/** DUT émis : son créateur, s'il est toujours membre. Annulé par l'OIC : tous les membres actifs de la structure. */
class NotifyDutMembers
{
    public function handle(DutStatusChanged $event): void
    {
        $issued = $event->status === DutStatus::Issued;
        $cancelledByOic = $event->status === DutStatus::Cancelled && $event->reason !== null;

        if ($issued || $cancelledByOic) {
            $recipients = $event->dut->organization->members()->where('is_active', true)
                ->when($issued, fn ($members) => $members->whereKey($event->dut->created_by))->get();

            Notification::send($recipients, new DutStatusUpdated($event->dut->withoutRelations(), $event->status, $event->reason));
        }
    }
}

<?php

namespace App\Listeners;

use App\Enums\OrganizationRole;
use App\Events\PaymentRefunded;
use App\Notifications\Payment\PaymentRefundRecorded;
use Illuminate\Support\Facades\Notification;

/** Remboursement : la personne qui a payé, ou, si elle n'est plus membre active, les titulaires et gestionnaires actifs. */
class NotifyPaymentRefund
{
    public function handle(PaymentRefunded $event): void
    {
        $payment = $event->payment->loadMissing('organization');
        $members = $payment->organization->members()->where('is_active', true)->get();
        $recipients = $members->where('id', $payment->created_by);

        if ($recipients->isEmpty()) {
            $recipients = $members->filter(fn ($member) => $member->membership->role !== OrganizationRole::Agent);
        }

        Notification::send($recipients, new PaymentRefundRecorded($payment->withoutRelations()));
    }
}

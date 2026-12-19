<?php

namespace App\Listeners;

use App\Enums\StaffRole;
use App\Enums\UserType;
use App\Events\PaymentToRegularize;
use App\Models\User;
use App\Notifications\Payment\PaymentNeedsRegularization;
use Illuminate\Support\Facades\Notification;

/** Argent reçu mais non appliqué : agents qui voient les paiements, pour régularisation. */
class NotifyFinanceOfficers
{
    public function handle(PaymentToRegularize $event): void
    {
        $officers = User::query()
            ->where(['type' => UserType::Staff, 'is_active' => true])
            ->whereHas('staffRoles', fn ($query) => $query->whereIn('role', [StaffRole::Finance, StaffRole::SuperAdmin]))
            ->get();

        Notification::send($officers, new PaymentNeedsRegularization($event->payment->withoutRelations(), $event->amountXof));
    }
}

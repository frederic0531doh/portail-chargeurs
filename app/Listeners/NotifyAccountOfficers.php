<?php

namespace App\Listeners;

use App\Enums\StaffRole;
use App\Enums\UserType;
use App\Enums\VerificationStatus;
use App\Events\OrganizationStatusChanged;
use App\Events\ShipperRegistered;
use App\Models\User;
use App\Notifications\Organization\OrganizationToReview;
use Illuminate\Support\Facades\Notification;

/** Nouvelle structure, ou structure corrigée, à vérifier. */
class NotifyAccountOfficers
{
    public function handle(ShipperRegistered|OrganizationStatusChanged $event): void
    {
        if ($event->organization->verification_status !== VerificationStatus::Pending) {
            return;
        }

        $officers = User::query()
            ->where(['type' => UserType::Staff, 'is_active' => true])
            ->whereHas('staffRoles', fn ($query) => $query->whereIn('role', [StaffRole::AccountOfficer, StaffRole::SuperAdmin]))
            ->get();

        Notification::send($officers, new OrganizationToReview($event->organization));
    }
}

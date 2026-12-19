<?php

namespace App\Listeners;

use App\Enums\VerificationStatus;
use App\Events\OrganizationStatusChanged;
use App\Notifications\Organization\OrganizationStatusUpdated;
use Illuminate\Support\Facades\Notification;

class NotifyOrganizationMembers
{
    public function handle(OrganizationStatusChanged $event): void
    {
        $status = $event->organization->verification_status;

        if ($status === VerificationStatus::Pending) {
            return; // renvoi par le chargeur : ce sont les agents qui sont prévenus
        }

        $members = $event->organization->members()->where('is_active', true)->get();

        Notification::send($members, new OrganizationStatusUpdated($event->organization, $status, $event->reason));
    }
}

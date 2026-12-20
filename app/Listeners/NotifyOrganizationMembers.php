<?php

namespace App\Listeners;

use App\Enums\OrganizationRole;
use App\Enums\VerificationStatus;
use App\Events\OrganizationDocumentRejected;
use App\Events\OrganizationStatusChanged;
use App\Notifications\Organization\OrganizationDocumentRefused;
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

        Notification::send($members, new OrganizationStatusUpdated($event->organization, $status, $event->reason, $event->reactivated));
    }

    /** Les seuls membres qui voient les pièces : titulaires et gestionnaires. */
    public function handleDocumentRejected(OrganizationDocumentRejected $event): void
    {
        $members = $event->organization->members()->where('is_active', true)
            ->wherePivotIn('role', [OrganizationRole::Owner->value, OrganizationRole::Manager->value])->get();

        Notification::send($members, new OrganizationDocumentRefused($event->organization->withoutRelations(), $event->kind, $event->reason));
    }
}

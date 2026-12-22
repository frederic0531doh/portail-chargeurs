<?php

namespace App\Listeners;

use App\Enums\FieldRequestStatus;
use App\Enums\OrganizationRole;
use App\Events\FieldRequestStatusChanged;
use App\Notifications\Field\FieldRequestUpdated;
use Illuminate\Support\Facades\Notification;

/**
 * Demande confirmée ou refusée : son créateur, s'il est encore membre actif de la structure ; sinon les titulaires et
 * gestionnaires actifs, pour que l'information ne se perde pas.
 */
class NotifyFieldRequestMembers
{
    public function handle(FieldRequestStatusChanged $event): void
    {
        if (! in_array($event->status, [FieldRequestStatus::Confirmed, FieldRequestStatus::Rejected], true)) {
            return;
        }

        $request = $event->request;
        $members = $request->organization->members()->where('is_active', true)->get();
        $recipients = $members->where('id', $request->created_by);

        if ($recipients->isEmpty()) {
            $recipients = $members->filter(fn ($member) => $member->membership->role !== OrganizationRole::Agent);
        }

        Notification::send($recipients, new FieldRequestUpdated($request->withoutRelations(), $event->status, $event->reason));
    }
}

<?php

namespace App\Listeners;

use App\Actions\Field\AssignFieldRequest;
use App\Enums\FieldRequestStatus;
use App\Events\FieldRequestStatusChanged;
use App\Notifications\Field\FieldRequestToReview;
use Illuminate\Support\Facades\Notification;

/** Demande envoyée : agents de terrain et super administrateurs actifs. */
class NotifyFieldOfficers
{
    public function handle(FieldRequestStatusChanged $event): void
    {
        if ($event->status === FieldRequestStatus::Submitted) {
            Notification::send(AssignFieldRequest::officers()->get(), new FieldRequestToReview($event->request->withoutRelations()));
        }
    }
}

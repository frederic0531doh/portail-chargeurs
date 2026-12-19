<?php

namespace App\Listeners;

use App\Actions\Bsc\AssignBscRequest;
use App\Enums\BscStatus;
use App\Events\BscStatusChanged;
use App\Notifications\Bsc\BscToReview;
use Illuminate\Support\Facades\Notification;

/** BSC soumis : l'agent instructeur s'il y en a déjà un (dossier complété), sinon tous les instructeurs. */
class NotifyBscOfficers
{
    public function handle(BscStatusChanged $event): void
    {
        if ($event->status !== BscStatus::Submitted) {
            return;
        }

        $officers = AssignBscRequest::officers()->get();
        $assignee = $officers->find($event->bsc->assigned_to);

        Notification::send($assignee ? [$assignee] : $officers, new BscToReview($event->bsc->withoutRelations()));
    }
}

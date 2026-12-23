<?php

namespace App\Jobs\Notice;

use App\Models\NotificationBroadcast;
use App\Notifications\Notice\BroadcastMessage;
use App\Support\Notice\NoticeRecipients;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Envoi ciblé de l'OIC à ses destinataires, par lots ; chaque lot met en file une notification par destinataire. Une
 * seule tentative : un nouvel essai renverrait le message aux lots déjà servis. `completed_at` marque la fin.
 */
class SendNotificationBroadcastJob implements ShouldQueue
{
    use Queueable;

    public const CHUNK = 500;

    public int $tries = 1;

    public function __construct(public NotificationBroadcast $broadcast) {}

    public function handle(): void
    {
        $broadcast = NotificationBroadcast::query()->find($this->broadcast->getKey());

        if ($broadcast === null || $broadcast->completed_at !== null) {
            return;
        }

        $notification = new BroadcastMessage($broadcast->withoutRelations());

        NoticeRecipients::query($broadcast->target, $broadcast->target_profile, $broadcast->target_organization_id)
            ->chunkById(self::CHUNK, fn (Collection $users) => Notification::send($users, $notification));

        $broadcast->forceFill(['completed_at' => now()])->save();
    }
}

<?php

namespace App\Jobs\Notice;

use App\Models\Notice;
use App\Notifications\Notice\NoticeBroadcast;
use App\Support\Notice\NoticeRecipients;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Envoi d'un avis à ses destinataires (NoticeRecipients::forNotice()), par lots. Chaque lot met en file une
 * notification par destinataire. Une seule tentative : un nouvel essai renverrait l'avis aux lots déjà servis.
 */
class SendNoticePushJob implements ShouldQueue
{
    use Queueable;

    public const CHUNK = 500;

    public int $tries = 1;

    public function __construct(public Notice $notice) {}

    public function handle(): void
    {
        $notice = Notice::query()->find($this->notice->getKey());

        if ($notice === null || ! $notice->is_published || $notice->push_target === null) {
            return; // retiré ou dépublié depuis l'envoi
        }

        $notification = new NoticeBroadcast($notice->withoutRelations());

        NoticeRecipients::forNotice($notice)->chunkById(self::CHUNK, fn (Collection $users) => Notification::send($users, $notification));
    }
}

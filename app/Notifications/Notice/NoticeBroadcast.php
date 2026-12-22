<?php

namespace App\Notifications\Notice;

use App\Models\Notice;
use App\Models\User;
use App\Services\Push\PushChannel;
use App\Services\Push\PushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Avis envoyé en notification push par l'OIC (App\Actions\Notice\SendNoticePush) : base et push, sans e-mail. Le texte
 * est celui de l'avis, dans la langue du destinataire (français à défaut d'anglais).
 */
class NoticeBroadcast extends Notification implements ShouldQueue
{
    use Queueable;

    /** Longueur du texte d'une notification push. */
    private const PUSH_BODY_LENGTH = 180;

    public function __construct(public readonly Notice $notice)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['database', PushChannel::class];
    }

    /** @return array<string, string|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'notice',
            'uuid' => $this->notice->uuid,
            'kind' => $this->notice->kind->value,
            'title' => $this->notice->t('title'),
            'body' => $this->summary(),
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage((string) $this->notice->t('title'), $this->summary(), [
            'type' => 'notice',
            'uuid' => $this->notice->uuid,
            'kind' => $this->notice->kind->value,
        ]);
    }

    private function summary(): string
    {
        return Str::limit(Str::squish(strip_tags((string) $this->notice->t('body'))), self::PUSH_BODY_LENGTH);
    }
}

<?php

namespace App\Notifications\Notice;

use App\Models\NotificationBroadcast;
use App\Models\User;
use App\Services\Push\PushChannel;
use App\Services\Push\PushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Message libre de l'OIC (App\Actions\Notice\SendNotificationBroadcast) : canal `push` = base et push FCM, canal `mail`
 * = e-mail. Texte dans la langue du destinataire, repli sur le français.
 */
class BroadcastMessage extends Notification implements ShouldQueue
{
    use Queueable;

    private const PUSH_BODY_LENGTH = 180;

    public function __construct(public readonly NotificationBroadcast $broadcast)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return [
            ...($this->broadcast->sendsPush() ? ['database', PushChannel::class] : []),
            ...($this->broadcast->sendsMail() ? ['mail'] : []),
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject((string) $this->broadcast->t('title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line((string) $this->broadcast->t('body'))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'broadcast',
            'uuid' => $this->broadcast->uuid,
            'title' => $this->broadcast->t('title'),
            'body' => $this->broadcast->t('body'),
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage((string) $this->broadcast->t('title'), Str::limit(Str::squish((string) $this->broadcast->t('body')), self::PUSH_BODY_LENGTH), [
            'type' => 'broadcast',
            'uuid' => $this->broadcast->uuid,
        ]);
    }
}

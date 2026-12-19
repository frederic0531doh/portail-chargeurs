<?php

namespace App\Services\Push;

use App\Models\User;
use Illuminate\Notifications\Notification;

/** Canal de notification : la notification expose `toPush(User $user): PushMessage`. */
class PushChannel
{
    public function __construct(private PushSender $sender) {}

    public function send(User $notifiable, Notification $notification): void
    {
        $tokens = $notifiable->devices()->pluck('push_token')->all();

        if ($tokens === []) {
            return;
        }

        $rejected = $this->sender->send($tokens, $notification->toPush($notifiable));
        $notifiable->devices()->whereIn('push_token', $rejected)->delete();
    }
}

<?php

namespace App\Notifications\Staff;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Compte désactivé par un super administrateur. Le motif reste dans le journal. */
class StaffDeactivated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('notifications.staff_deactivated.subject'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__('notifications.staff_deactivated.intro'))
            ->line(__('notifications.staff_password_reset.ignore'))
            ->salutation(__('notifications.salutation'));
    }
}

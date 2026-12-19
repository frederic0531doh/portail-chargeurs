<?php

namespace App\Notifications\Staff;

use App\Models\User;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Double authentification retirée par un super administrateur. Le motif reste dans le journal. */
class StaffTwoFactorReset extends Notification implements ShouldQueue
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
            ->subject(__('notifications.staff_two_factor_reset.subject'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__('notifications.staff_two_factor_reset.intro'))
            ->line(__('notifications.staff_two_factor_reset.next'))
            ->action(__('notifications.staff_two_factor_reset.action'), PortailUrl::to('admin/connexion', 'fr')) // pas de /en/admin
            ->line(__('notifications.staff_two_factor_reset.ignore'))
            ->salutation(__('notifications.salutation'));
    }
}

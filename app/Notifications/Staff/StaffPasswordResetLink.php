<?php

namespace App\Notifications\Staff;

use App\Models\User;
use App\Notifications\Account\ResetPasswordLink;
use Illuminate\Notifications\Messages\MailMessage;

/** Lien envoyé à un agent à la demande d'un super administrateur. Le motif reste dans le journal. */
class StaffPasswordResetLink extends ResetPasswordLink
{
    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('notifications.staff_password_reset.subject'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__('notifications.staff_password_reset.intro'))
            ->action(__('notifications.password_reset.action'), $this->url($notifiable))
            ->line(__('notifications.password_reset.expires', ['minutes' => config('auth.passwords.users.expire')]))
            ->line(__('notifications.staff_password_reset.ignore'))
            ->salutation(__('notifications.salutation'));
    }
}

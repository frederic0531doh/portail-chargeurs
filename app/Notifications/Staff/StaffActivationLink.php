<?php

namespace App\Notifications\Staff;

use App\Models\User;
use App\Notifications\Account\ResetPasswordLink;
use Illuminate\Notifications\Messages\MailMessage;

/** Premier lien d'un agent dont le compte vient d'être créé : choix du mot de passe, puis double authentification. */
class StaffActivationLink extends ResetPasswordLink
{
    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('notifications.staff_activation.subject'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__('notifications.staff_activation.intro'))
            ->action(__('notifications.staff_activation.action'), $this->url($notifiable))
            ->line(__('notifications.staff_activation.expires', ['hours' => config('portail.auth.staff_activation_ttl_hours')]))
            ->line(__('notifications.staff_activation.next'))
            ->salutation(__('notifications.salutation'));
    }
}

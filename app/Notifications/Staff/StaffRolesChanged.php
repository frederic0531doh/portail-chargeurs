<?php

namespace App\Notifications\Staff;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Rôles modifiés par un super administrateur. */
class StaffRolesChanged extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<StaffRole>  $roles  rôles après le changement */
    public function __construct(public readonly array $roles)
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
            ->subject(__('notifications.staff_roles_changed.subject'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__('notifications.staff_roles_changed.intro'))
            ->line(__('notifications.staff_roles_changed.roles', [
                'roles' => implode(', ', array_map(fn (StaffRole $role) => $role->label(), $this->roles)),
            ]))
            ->line(__('notifications.staff_password_reset.ignore'))
            ->salutation(__('notifications.salutation'));
    }
}

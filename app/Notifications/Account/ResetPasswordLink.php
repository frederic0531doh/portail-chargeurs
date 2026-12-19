<?php

namespace App\Notifications\Account;

use App\Models\User;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Portail web : lien vers la page de réinitialisation (route `password.reset`, créée par portail-web). */
class ResetPasswordLink extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const PATH = 'reinitialiser-mot-de-passe';

    public function __construct(public readonly string $token)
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
            ->subject(__('notifications.password_reset.subject'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__('notifications.password_reset.intro'))
            ->action(__('notifications.password_reset.action'), $this->url($notifiable))
            ->line(__('notifications.password_reset.expires', ['minutes' => config('auth.passwords.users.expire')]))
            ->line(__('notifications.password_reset.ignore'))
            ->salutation(__('notifications.salutation'));
    }

    protected function url(User $user): string
    {
        return PortailUrl::to(self::PATH.'/'.$this->token, app()->getLocale())
            .'?'.http_build_query(['email' => $user->getEmailForPasswordReset()]);
    }
}

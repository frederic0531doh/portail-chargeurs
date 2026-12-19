<?php

namespace App\Notifications\Account;

use App\Models\User;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyEmailAddress extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ?string $code)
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
            ->subject(__('notifications.verify_email.subject'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__('notifications.verify_email.intro'))
            ->action(__('notifications.verify_email.action'), $this->url($notifiable))
            ->lineIf($this->code !== null, __('notifications.verify_email.code', [
                'code' => $this->code,
                'minutes' => config('portail.auth.code_ttl_minutes'),
            ]))
            ->line(__('notifications.verify_email.ignore'))
            ->salutation(__('notifications.salutation'));
    }

    private function url(User $user): string
    {
        return PortailUrl::signedRoute('verification.verify', [
            'id' => $user->uuid,
            'hash' => sha1($user->getEmailForVerification()),
        ], app()->getLocale(), now()->addMinutes(config('auth.verification.expire', 60)));
    }
}

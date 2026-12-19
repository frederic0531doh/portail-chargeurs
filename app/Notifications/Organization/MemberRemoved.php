<?php

namespace App\Notifications\Organization;

use App\Models\User;
use App\Support\MailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** La personne retirée n'a plus accès à la structure : e-mail et notification en base, sans lien. */
class MemberRemoved extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $organization)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->text('title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->text('body', MailText::plain($this->organization)))
            ->line($this->text('contact'))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string> */
    public function toArray(User $notifiable): array
    {
        return ['type' => 'account', 'title' => $this->text('title'), 'body' => $this->text('body', $this->organization)];
    }

    private function text(string $part, string $organization = ''): string
    {
        return __('notifications.organization.member_removed.'.$part, ['organization' => $organization]);
    }
}

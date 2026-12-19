<?php

namespace App\Notifications\Organization;

use App\Models\OrganizationInvitation;
use App\Support\DisplayDate;
use App\Support\MailText;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Lien d'invitation, envoyé à une adresse qui n'a pas forcément de compte. Même texte dans les deux cas. */
class MemberInvited extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** Page à créer par portail-web, hors du groupe `/espace`. */
    public const PATH = 'invitation';

    public function __construct(public readonly OrganizationInvitation $invitation, public readonly string $token)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('notifications.organization.invitation.subject'))
            ->greeting(__('notifications.organization.invitation.greeting'))
            ->line(__('notifications.organization.invitation.intro', [
                'organization' => MailText::plain($this->invitation->organization->legal_name),
                'role' => $this->invitation->role->label(),
            ]))
            ->line(__('notifications.organization.invitation.account'))
            ->action(__('notifications.organization.invitation.action'), PortailUrl::to(self::PATH.'/'.$this->token, app()->getLocale()))
            ->line(__('notifications.organization.invitation.expires', ['date' => DisplayDate::format($this->invitation->expires_at)]))
            ->line(__('notifications.organization.invitation.ignore'))
            ->salutation(__('notifications.salutation'));
    }
}

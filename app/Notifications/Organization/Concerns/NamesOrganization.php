<?php

namespace App\Notifications\Organization\Concerns;

use App\Models\User;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

/** Notification qui porte sur une structure (`$organization`) : son nom est toujours cité. */
trait NamesOrganization
{
    /** Nom saisi par un chargeur : neutralisé dans un e-mail. */
    private function mailName(): string
    {
        return MailText::plain($this->organization->legal_name);
    }

    /** « Ma structure » affiche la structure active, qui n'est pas forcément celle de ce message. */
    private function addSwitchHint(MailMessage $mail, User $notifiable): MailMessage
    {
        return $mail->lineIf($notifiable->organizations()->count() > 1, __('notifications.organization.several', ['organization' => $this->mailName()]));
    }
}

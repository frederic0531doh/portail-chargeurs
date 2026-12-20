<?php

namespace App\Notifications\Organization;

use App\Enums\OrganizationDocumentKind;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Organization\Concerns\NamesOrganization;
use App\Services\Push\PushChannel;
use App\Services\Push\PushMessage;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Pièce de vérification refusée : titulaires et gestionnaires de la structure. */
class OrganizationDocumentRefused extends Notification implements ShouldQueue
{
    use NamesOrganization, Queueable;

    public function __construct(
        public readonly Organization $organization,
        public readonly OrganizationDocumentKind $kind,
        public readonly string $reason,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['database', 'mail', PushChannel::class];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->text('title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->text('body', $this->mailName()))
            ->line(__('notifications.reason', ['reason' => $this->reason]))
            ->action(__('notifications.open'), PortailUrl::to('espace/structure', app()->getLocale()));

        return $this->addSwitchHint($mail, $notifiable)->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'organization',
            'uuid' => $this->organization->uuid,
            'title' => $this->text('title'),
            'body' => $this->text('body'),
            'reason' => $this->reason,
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage($this->text('title'), $this->text('body'), ['type' => 'organization', 'uuid' => $this->organization->uuid]);
    }

    private function text(string $part, ?string $organization = null): string
    {
        return __('notifications.organization.document_rejected.'.$part, [
            'document' => $this->kind->label(), 'organization' => $organization ?? $this->organization->legal_name,
        ]);
    }
}

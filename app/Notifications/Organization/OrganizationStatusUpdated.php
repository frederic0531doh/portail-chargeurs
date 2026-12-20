<?php

namespace App\Notifications\Organization;

use App\Enums\VerificationStatus;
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

/** Structure vérifiée, refusée, suspendue ou réactivée : membres de la structure. */
class OrganizationStatusUpdated extends Notification implements ShouldQueue
{
    use NamesOrganization, Queueable;

    public function __construct(
        public readonly Organization $organization,
        public readonly VerificationStatus $status,
        public readonly ?string $reason = null,
        public readonly bool $reactivated = false,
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
            ->lineIf($this->reason !== null, __('notifications.reason', ['reason' => $this->reason]))
            ->action(__('notifications.open'), PortailUrl::to('espace/structure', app()->getLocale()));

        return $this->addSwitchHint($mail, $notifiable)->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'organization',
            'uuid' => $this->organization->uuid,
            'status' => $this->status->value,
            'title' => $this->text('title'),
            'body' => $this->text('body'),
            'reason' => $this->reason,
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage($this->text('title'), $this->text('body'), [
            'type' => 'organization',
            'uuid' => $this->organization->uuid,
        ]);
    }

    private function text(string $part, ?string $organization = null): string
    {
        $event = $this->reactivated ? 'reactivated' : $this->status->value;

        return __("notifications.organization.{$event}.{$part}", ['organization' => $organization ?? $this->organization->legal_name]);
    }
}

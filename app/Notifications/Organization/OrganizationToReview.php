<?php

namespace App\Notifications\Organization;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** File d'attente des comptes : agents chargés de la vérification. */
class OrganizationToReview extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Organization $organization)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'organization',
            'uuid' => $this->organization->uuid,
            'title' => __('notifications.organization.to_review.title'),
            'body' => __('notifications.organization.to_review.body', ['name' => $this->organization->legal_name]),
        ];
    }
}

<?php

namespace App\Notifications\Field;

use App\Models\FieldRequest;
use App\Models\User;
use App\Services\Push\PushChannel;
use App\Services\Push\PushMessage;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Route;

/** Demande de terrain envoyée par un chargeur : agents de terrain. */
class FieldRequestToReview extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly FieldRequest $request)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['database', 'mail', PushChannel::class];
    }

    public function toMail(User $notifiable): MailMessage
    {
        // Fiche de portail-admin, dès qu'elle existe ; l'administration est en français, sans préfixe de langue.
        $path = Route::has('admin.field.show') ? 'admin/terrain/demandes/'.$this->request->uuid : 'admin';

        return (new MailMessage)
            ->subject($this->text('title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->text('body'))
            ->action(__('notifications.field.open_admin'), PortailUrl::to($path, 'fr'))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'field_request',
            'uuid' => $this->request->uuid,
            'reference' => $this->request->reference,
            'field_type' => $this->request->type->value,
            'title' => $this->text('title'),
            'body' => $this->text('body'),
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage($this->text('title'), $this->text('body'), ['type' => 'field_request', 'uuid' => $this->request->uuid]);
    }

    private function text(string $part): string
    {
        return __('notifications.field.to_review.'.$part, ['reference' => $this->request->reference, 'service' => $this->request->type->label()]);
    }
}

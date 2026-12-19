<?php

namespace App\Notifications\Bsc;

use App\Models\BscRequest;
use App\Models\User;
use App\Services\Push\PushChannel;
use App\Services\Push\PushMessage;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Route;

/** BSC soumis, pour la première fois ou après un complément : agents instructeurs. */
class BscToReview extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly BscRequest $bsc)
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
        $path = Route::has('admin.bsc.show') ? 'admin/bsc/'.$this->bsc->uuid : 'admin';

        return (new MailMessage)
            ->subject($this->text('title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->text('body'))
            ->action(__('notifications.bsc.open'), PortailUrl::to($path, 'fr'))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'bsc',
            'uuid' => $this->bsc->uuid,
            'reference' => $this->bsc->reference,
            'title' => $this->text('title'),
            'body' => $this->text('body'),
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage($this->text('title'), $this->text('body'), ['type' => 'bsc', 'uuid' => $this->bsc->uuid]);
    }

    private function text(string $part): string
    {
        return __('notifications.bsc.to_review.'.$part, ['reference' => $this->bsc->reference]);
    }
}

<?php

namespace App\Notifications\Dut;

use App\Enums\DutStatus;
use App\Models\DutDocument;
use App\Models\User;
use App\Services\Push\PushChannel;
use App\Services\Push\PushMessage;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** DUT émis, ou annulé par l'OIC. Le texte ne cite que la référence. */
class DutStatusUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly DutDocument $dut,
        public readonly DutStatus $status,
        public readonly ?string $reason = null,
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
        return (new MailMessage)
            ->subject($this->text('title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->text('body'))
            ->lineIf($this->reason !== null, __('notifications.reason', ['reason' => $this->reason]))
            ->action(__('notifications.dut.open'), PortailUrl::to('espace/dut/'.$this->dut->uuid, app()->getLocale()))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'dut',
            'uuid' => $this->dut->uuid,
            'reference' => $this->dut->reference,
            'status' => $this->status->value,
            'title' => $this->text('title'),
            'body' => $this->text('body'),
            'reason' => $this->reason,
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage($this->text('title'), $this->text('body'), ['type' => 'dut', 'uuid' => $this->dut->uuid]);
    }

    private function text(string $part): string
    {
        return __("notifications.dut.{$this->status->value}.{$part}", ['reference' => $this->dut->reference]);
    }
}

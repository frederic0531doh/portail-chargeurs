<?php

namespace App\Notifications\Bsc;

use App\Enums\BscFeeDecision;
use App\Enums\BscStatus;
use App\Models\BscRequest;
use App\Models\User;
use App\Services\Push\PushChannel;
use App\Services\Push\PushMessage;
use App\Support\Money;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Complément demandé, paiement attendu, BSC validé ou refusé : membres de la structure. */
class BscStatusUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly BscRequest $bsc,
        public readonly BscStatus $status,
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
        // Les frais peuvent être supprimés entre la mise en file et l'envoi.
        $due = $this->status === BscStatus::AwaitingPayment && $this->bsc->amount_xof !== null;
        $waived = $this->status === BscStatus::Validated && $this->bsc->fee_decision === BscFeeDecision::Waived;

        return (new MailMessage)
            ->subject($this->text('title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->text('body'))
            ->lineIf($this->reason !== null, __('notifications.reason', ['reason' => $this->reason]))
            ->lineIf($due, __('notifications.bsc.amount', ['amount' => Money::xof((int) $this->bsc->amount_xof)]))
            ->lineIf($waived, __('notifications.bsc.no_fee'))
            ->action(__('notifications.bsc.open'), PortailUrl::to('espace/bsc/'.$this->bsc->uuid, app()->getLocale()))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'bsc',
            'uuid' => $this->bsc->uuid,
            'reference' => $this->bsc->reference,
            'status' => $this->status->value,
            'title' => $this->text('title'),
            'body' => $this->text('body'),
            'reason' => $this->reason,
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage($this->text('title'), $this->text('body'), ['type' => 'bsc', 'uuid' => $this->bsc->uuid]);
    }

    private function text(string $part): string
    {
        return __("notifications.bsc.{$this->status->value}.{$part}", ['reference' => $this->bsc->reference]);
    }
}

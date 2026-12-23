<?php

namespace App\Notifications\Payment;

use App\Models\Payment;
use App\Models\User;
use App\Services\Push\PushChannel;
use App\Services\Push\PushMessage;
use App\Support\Money;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Remboursement enregistré par l'OIC : personne qui a payé (ou titulaires et gestionnaires), avec motif et référence du virement. */
class PaymentRefundRecorded extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Payment $payment)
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
        return (new MailMessage)
            ->subject(__('notifications.payment_refund.title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->body())
            ->line(__('notifications.reason', ['reason' => $this->payment->refund_reason]))
            ->line(__('notifications.payment_refund.transfer', ['transfer' => $this->payment->refund_reference]))
            ->action(__('notifications.open'), PortailUrl::to('espace', app()->getLocale()))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'payment',
            'uuid' => $this->payment->uuid,
            'event' => 'refunded',
            'title' => __('notifications.payment_refund.title'),
            'body' => $this->body(),
            'reason' => $this->payment->refund_reason,
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage(__('notifications.payment_refund.title'), $this->body(), ['type' => 'payment', 'uuid' => $this->payment->uuid, 'event' => 'refunded']);
    }

    private function body(): string
    {
        $payable = $this->payment->payable()->first();

        return __('notifications.payment_refund.body', [
            'amount' => Money::xof($this->payment->amount_xof),
            'reference' => (string) ($payable?->reference ?? ''),
        ]);
    }
}

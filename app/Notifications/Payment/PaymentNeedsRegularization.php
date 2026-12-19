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
use Illuminate\Support\Facades\Route;

/** Paiement réussi chez le prestataire mais non appliqué au dossier : agents `finance` et super administrateurs. */
class PaymentNeedsRegularization extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  int  $amountXof  montant annoncé par le prestataire */
    public function __construct(public readonly Payment $payment, public readonly int $amountXof) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['database', 'mail', PushChannel::class];
    }

    public function toMail(User $notifiable): MailMessage
    {
        // Fiche de portail-admin, dès qu'elle existe ; l'administration est en français, sans préfixe de langue.
        $path = Route::has('admin.payments.show') ? 'admin/paiements/'.$this->payment->uuid : 'admin';

        return (new MailMessage)
            ->subject($this->text('title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->text('body'))
            ->line($this->text('identifier'))
            ->line($this->text('next'))
            ->action($this->text('open'), PortailUrl::to($path, 'fr'))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|int|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'payment',
            'uuid' => $this->payment->uuid,
            'reference' => $this->payment->payable?->reference,
            'amount_xof' => $this->amountXof,
            'title' => $this->text('title'),
            'body' => $this->text('body'),
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage($this->text('title'), $this->text('body'), ['type' => 'payment', 'uuid' => $this->payment->uuid]);
    }

    private function text(string $part): string
    {
        return __('notifications.payment.to_regularize.'.$part, [
            'reference' => (string) $this->payment->payable?->reference,
            'amount' => Money::xof($this->amountXof),
            'uuid' => $this->payment->uuid,
        ]);
    }
}

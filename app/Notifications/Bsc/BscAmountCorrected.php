<?php

namespace App\Notifications\Bsc;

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

/** Montant à payer corrigé par l'OIC : membres de la structure. Sans le motif, réservé aux agents. */
class BscAmountCorrected extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  int  $amountXof  figé : le dossier peut être corrigé de nouveau avant l'envoi */
    public function __construct(public readonly BscRequest $bsc, public readonly int $amountXof)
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
            ->subject($this->text('title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->text('body'))
            ->line($this->text('old_page'))
            ->action(__('notifications.bsc.open'), PortailUrl::to('espace/bsc/'.$this->bsc->uuid, app()->getLocale()))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|int> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'bsc',
            'uuid' => $this->bsc->uuid,
            'reference' => $this->bsc->reference,
            'amount_xof' => $this->amountXof,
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
        return __('notifications.bsc.amount_corrected.'.$part, [
            'reference' => $this->bsc->reference,
            'amount' => Money::xof($this->amountXof),
        ]);
    }
}

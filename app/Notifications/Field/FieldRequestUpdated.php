<?php

namespace App\Notifications\Field;

use App\Enums\FieldRequestStatus;
use App\Models\FieldRequest;
use App\Models\User;
use App\Services\Push\PushChannel;
use App\Services\Push\PushMessage;
use App\Support\Money;
use App\Support\PortailUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Demande de terrain confirmée (avec le montant s'il y en a un) ou refusée (avec le motif). Le texte cite la référence. */
class FieldRequestUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly FieldRequest $request,
        public readonly FieldRequestStatus $status,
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
        $amount = $this->status === FieldRequestStatus::Confirmed ? $this->request->amount_xof : null;

        return (new MailMessage)
            ->subject($this->text('title'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->text('body'))
            ->lineIf($amount !== null, __('notifications.field.amount', ['amount' => $amount ? Money::xof((int) $amount) : '']))
            ->lineIf($this->reason !== null, __('notifications.reason', ['reason' => $this->reason]))
            ->action(__('notifications.field.open'), PortailUrl::to($this->path(), app()->getLocale()))
            ->salutation(__('notifications.salutation'));
    }

    /** @return array<string, string|int|null> */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'field_request',
            'uuid' => $this->request->uuid,
            'reference' => $this->request->reference,
            'field_type' => $this->request->type->value,
            'status' => $this->status->value,
            'title' => $this->text('title'),
            'body' => $this->text('body'),
            'reason' => $this->reason,
        ];
    }

    public function toPush(User $notifiable): PushMessage
    {
        return new PushMessage($this->text('title'), $this->text('body'), [
            'type' => 'field_request', 'uuid' => $this->request->uuid, 'status' => $this->status->value,
        ]);
    }

    /** Fiche de la demande dans l'espace chargeur (`app.field.show`, écran de portail-web) : motif, montant, paiement. */
    public function path(): string
    {
        return 'espace/terrain/demandes/'.$this->request->uuid;
    }

    private function text(string $part): string
    {
        return __("notifications.field.{$this->status->value}.{$part}", [
            'reference' => $this->request->reference,
            'service' => $this->request->type->label(),
        ]);
    }
}

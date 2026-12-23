<?php

namespace App\Http\Requests\Portail\Ticket\Concerns;

use App\Http\Controllers\Portail\Support\TicketScreen;

/** Noms et messages des champs d'un ticket, en français ou en anglais, pour les formulaires du portail. */
trait ExplainsTicketFields
{
    /** @return array<string, string> */
    public function messages(): array
    {
        $tooLarge = __('portail.tickets.errors.attachment_too_large', ['limit' => TicketScreen::attachmentLimit()]);

        return [
            'service.exists' => __('domain.ticket_service'),
            'attachment.max' => $tooLarge,
            'attachment.uploaded' => $tooLarge,
            'attachment.file' => __('portail.tickets.errors.attachment_type'),
        ];
    }

    /** @return array<string, string> nom, e-mail et téléphone : lang/{fr,en}/validation.php */
    public function attributes(): array
    {
        return [
            'service' => mb_strtolower(__('portail.tickets.create.service')),
            'subject' => mb_strtolower(__('portail.tickets.create.subject')),
            'body' => mb_strtolower(__('portail.tickets.create.body')),
            'attachment' => mb_strtolower(__('portail.tickets.show.attachment')),
        ];
    }
}

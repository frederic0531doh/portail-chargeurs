<?php

namespace App\Http\Requests\Portail\Ticket;

use App\Actions\Ticket\ReplyToTicket;
use App\Http\Requests\Portail\Ticket\Concerns\ExplainsTicketFields;
use Illuminate\Foundation\Http\FormRequest;

/** Réponse du chargeur sur la fiche d'un ticket ; droits et statut contrôlés par l'action (ReplyToTicket). */
class ReplyTicketRequest extends FormRequest
{
    use ExplainsTicketFields;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ReplyToTicket::rules();
    }

    protected function getRedirectUrl(): string
    {
        return route('app.tickets.show', $this->route('ticket')).'#repondre';
    }
}

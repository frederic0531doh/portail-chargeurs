<?php

namespace App\Http\Requests\Portail\Ticket;

use App\Actions\Ticket\OpenGuestTicket;
use App\Http\Requests\Portail\Ticket\Concerns\ExplainsTicketFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Ticket sans compte depuis /aide#ticket : règles de l'action (OpenGuestTicket), qui les refait et contrôle aussi le
 * champ piège et le jeton de formulaire (TicketSpamGuard).
 */
class StoreGuestTicketRequest extends FormRequest
{
    use ExplainsTicketFields;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return OpenGuestTicket::rules();
    }

    protected function getRedirectUrl(): string
    {
        return route('help').'#ticket';
    }
}

<?php

namespace App\Http\Requests\Portail\Ticket;

use App\Actions\Ticket\OpenTicket;
use App\Http\Requests\Portail\Ticket\Concerns\ExplainsTicketFields;
use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Ticket ouvert depuis /espace/assistance/nouveau : règles de l'action (OpenTicket), qui les refait. */
class StoreTicketRequest extends FormRequest
{
    use ExplainsTicketFields;

    public function authorize(): bool
    {
        return Gate::allows('create', [Ticket::class, $this->user()->currentOrganization()]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return OpenTicket::rules();
    }

    protected function getRedirectUrl(): string
    {
        return route('app.tickets.create');
    }
}

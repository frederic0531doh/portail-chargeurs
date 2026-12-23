<?php

namespace App\Http\Requests\Api\V1\Ticket;

use App\Actions\Ticket\OpenGuestTicket;
use App\Actions\Ticket\OpenTicket;
use Illuminate\Foundation\Http\FormRequest;

/** Sans jeton : règles de l'invité (nom, e-mail) ; avec un jeton : sujet, message, service et pièce jointe. */
class StoreTicketRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return $this->bearerToken() === null ? OpenGuestTicket::rules() : OpenTicket::rules();
    }
}

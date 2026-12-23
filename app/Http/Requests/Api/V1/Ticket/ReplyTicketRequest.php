<?php

namespace App\Http\Requests\Api\V1\Ticket;

use App\Actions\Ticket\ReplyToTicket;
use Illuminate\Foundation\Http\FormRequest;

/** Réponse du demandeur ; mêmes règles que l'action (pièce jointe facultative en multipart/form-data). */
class ReplyTicketRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ReplyToTicket::rules();
    }
}

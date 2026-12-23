<?php

namespace App\Http\Requests\Admin;

use App\Actions\Ticket\AnswerTicket;
use Illuminate\Foundation\Http\FormRequest;

/** Réponse visible d'un agent, pièce jointe facultative : règles du domaine (AnswerTicket). Droits : l'action. */
class AnswerTicketRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return AnswerTicket::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['body' => 'réponse', 'attachment' => 'pièce jointe'];
    }
}

<?php

namespace App\Http\Requests\Admin;

use App\Actions\Ticket\AddTicketNote;
use Illuminate\Foundation\Http\FormRequest;

/** Note interne d'un agent : règles du domaine (AddTicketNote). Droits : l'action. */
class TicketNoteRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return AddTicketNote::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['body' => 'note interne'];
    }
}

<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * Agent choisi pour un ticket. Seule l'existence du compte d'agent est contrôlée ici : son admissibilité
 * (TicketPolicy::canBeAssigned()) l'est par AssignTicket, qui refuse avec `ticket.invalid_assignee`.
 */
class AssignTicketRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['agent' => ['required', 'uuid']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['agent' => 'agent'];
    }

    public function assignee(): User
    {
        return User::query()->where('type', UserType::Staff)->where('uuid', $this->validated('agent'))->firstOr(
            fn () => throw ValidationException::withMessages(['agent' => 'Choisissez un agent de la liste.'])
        );
    }
}

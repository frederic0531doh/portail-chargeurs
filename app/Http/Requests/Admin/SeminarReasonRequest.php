<?php

namespace App\Http\Requests\Admin;

use App\Actions\Seminar\RefuseSeminarRegistration;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Motif d'un refus d'inscription ou de l'annulation d'une session (même règle dans RefuseSeminarRegistration et
 * CancelSeminarSession), lu par les inscrits. Les droits sont vérifiés par la route et l'action.
 */
class SeminarReasonRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return RefuseSeminarRegistration::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'Saisissez le motif : les inscrits le liront.',
            'reason.max' => 'Le motif compte 500 caractères au plus.',
        ];
    }

    public function reason(): string
    {
        return $this->validated('reason');
    }
}

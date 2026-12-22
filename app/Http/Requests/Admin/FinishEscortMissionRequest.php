<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Fin d'une mission d'escorte, avec un rapport facultatif lu par l'OIC seulement. Les droits sont vérifiés par l'action. */
class FinishEscortMissionRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['report' => ['nullable', 'string', 'max:5000']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['report' => 'rapport de mission'];
    }

    public function report(): ?string
    {
        $report = $this->validated('report');

        return is_string($report) && trim($report) !== '' ? trim($report) : null;
    }
}

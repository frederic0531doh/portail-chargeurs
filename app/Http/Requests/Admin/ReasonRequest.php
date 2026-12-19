<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Motif saisi dans une modale de <x-admin.action-panel>. Les droits sont vérifiés par l'action métier. */
class ReasonRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:2000']];
    }

    public function reason(): string
    {
        return $this->validated('reason');
    }
}

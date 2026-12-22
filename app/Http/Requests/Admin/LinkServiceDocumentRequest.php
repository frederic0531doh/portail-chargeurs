<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Document à rattacher à une fiche : un document existant, désigné par son `uuid`. La règle « sans fiche » est celle de l'action. */
class LinkServiceDocumentRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'document' => ['required', 'string', 'uuid', Rule::exists('documents', 'uuid')->whereNull('deleted_at')],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['document' => 'document'];
    }
}

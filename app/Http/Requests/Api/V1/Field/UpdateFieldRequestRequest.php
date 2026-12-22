<?php

namespace App\Http\Requests\Api\V1\Field;

use App\Enums\FieldRequestType;
use App\Models\FieldRequest;
use App\Support\Field\FieldRequestFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * `requested_for` et `details` d'un brouillon, validés selon le type de la demande (App\Support\Field\Details) : seuls
 * les champs présents changent. Le type ne change pas ; tout autre champ est ignoré.
 */
class UpdateFieldRequestRequest extends FormRequest
{
    /** Type dont les règles s'appliquent : celui de la demande. */
    public function fieldType(): ?FieldRequestType
    {
        $request = $this->route('fieldRequest');

        return $request instanceof FieldRequest ? $request->type : null;
    }

    protected function prepareForValidation(): void
    {
        if ($type = $this->fieldType()) {
            $this->merge(FieldRequestFields::normalize($this->all(), $type));
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return FieldRequestFields::rules($this->fieldType());
    }
}

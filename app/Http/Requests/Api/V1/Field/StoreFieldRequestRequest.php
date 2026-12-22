<?php

namespace App\Http\Requests\Api\V1\Field;

use App\Actions\Field\CreateFieldRequest;
use App\Enums\FieldRequestType;

/** `type` obligatoire, puis les champs de ce type (App\Support\Field\Details), tous facultatifs pour un brouillon. */
class StoreFieldRequestRequest extends UpdateFieldRequestRequest
{
    public function fieldType(): ?FieldRequestType
    {
        return is_string($this->input('type')) ? FieldRequestType::tryFrom($this->input('type')) : null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return CreateFieldRequest::rules($this->fieldType());
    }
}

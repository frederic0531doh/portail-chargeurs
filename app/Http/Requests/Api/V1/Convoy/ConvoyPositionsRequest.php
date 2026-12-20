<?php

namespace App\Http\Requests\Api\V1\Convoy;

use App\Support\Convoy\ConvoyFields;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/** `?since=` : ISO 8601, ou date et heure d'Abidjan sans fuseau. */
class ConvoyPositionsRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['since' => ['sometimes', 'nullable', 'string', ConvoyFields::dateRule()]];
    }

    public function since(): ?CarbonImmutable
    {
        return ConvoyFields::parseDate($this->validated('since'));
    }
}

<?php

namespace App\Http\Resources\V1;

use App\Models\DutDocument;
use App\Support\Dut\DutFields;
use Illuminate\Http\Request;

/** @mixin DutDocument */
class DutDetailResource extends DutResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'missing_fields' => $this->isEditable() ? DutFields::missing($this->resource) : [],
            'verification_url' => $this->verificationUrl(), // contenu du QR code
        ];
    }
}

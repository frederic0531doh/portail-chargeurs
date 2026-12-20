<?php

namespace App\Http\Requests\Api\V1\Convoy;

use App\Actions\Convoy\IngestPositions;
use Illuminate\Foundation\Http\FormRequest;

class StorePositionsRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return IngestPositions::rules();
    }
}

<?php

namespace App\Http\Requests\Api\V1\Convoy;

use App\Actions\Convoy\CreateConvoy;
use Illuminate\Foundation\Http\FormRequest;

class StoreConvoyRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return CreateConvoy::rules();
    }
}

<?php

namespace App\Http\Requests\Api\V1;

use App\Actions\Account\RegisterShipper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...RegisterShipper::rules(),
            'device_name' => ['required', 'string', 'max:255'],
        ];
    }
}

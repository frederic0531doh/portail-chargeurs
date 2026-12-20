<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\CurrentPassword;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class UpdatePasswordRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'current_password' => ['bail', 'required', 'string', new CurrentPassword($this->user())],
            'password' => ['required', 'string', 'max:255', 'confirmed', Password::default()],
        ];
    }
}

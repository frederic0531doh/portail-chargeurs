<?php

namespace App\Http\Requests\Api\V1;

use App\Actions\Account\UpdateProfile;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMeRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return UpdateProfile::rules();
    }
}

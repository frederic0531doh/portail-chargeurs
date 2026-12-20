<?php

namespace App\Http\Requests\Admin;

use App\Actions\Staff\UpdateStaffMember;
use Illuminate\Foundation\Http\FormRequest;

/** Règles du domaine, sans l'e-mail : il ne se change pas. Les droits sont vérifiés par l'action métier. */
class UpdateStaffRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...UpdateStaffMember::rules(), 'fingerprint' => ['required', 'string']];
    }
}

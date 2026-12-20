<?php

namespace App\Http\Requests\Admin;

use App\Actions\Staff\CreateStaffMember;
use Illuminate\Foundation\Http\FormRequest;

/** Règles du domaine. Les droits sont vérifiés par l'action métier. */
class StoreStaffRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return CreateStaffMember::rules();
    }
}

<?php

namespace App\Http\Requests\Admin;

use App\Actions\Seminar\RecordSeminarAttendance;
use Illuminate\Foundation\Http\FormRequest;

/** Présence groupée : identifiants (`uuid`) des inscriptions confirmées cochées. Règles de l'action, qui les refait. */
class RecordSeminarAttendanceRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return RecordSeminarAttendance::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'registrations.required' => 'Cochez au moins un participant présent.',
            'registrations.*' => 'La liste des participants est invalide : rechargez la page, puis recommencez.',
        ];
    }

    /** @return list<string> */
    public function registrations(): array
    {
        return array_values($this->validated('registrations'));
    }
}

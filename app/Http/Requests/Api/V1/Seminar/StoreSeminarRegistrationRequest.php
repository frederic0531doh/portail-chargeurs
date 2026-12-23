<?php

namespace App\Http\Requests\Api\V1\Seminar;

use App\Actions\Seminar\RegisterSeminarParticipant;
use Illuminate\Foundation\Http\FormRequest;

/** Participant inscrit au nom de la structure active ; mêmes règles que l'action. */
class StoreSeminarRegistrationRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return RegisterSeminarParticipant::rules();
    }
}

<?php

namespace App\Http\Requests\Portail\Seminar;

use App\Actions\Seminar\RegisterSeminarParticipant;
use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Inscription d'un participant depuis le calendrier de /espace/carte. Règles de l'action (RegisterSeminarParticipant),
 * qui les refait ; une erreur rouvre le formulaire de la même session (`?inscription=`).
 */
class RegisterParticipantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', [SeminarRegistration::class, $this->user()->currentOrganization()]);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return RegisterSeminarParticipant::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'participant_email.email' => __('portail.seminars.errors.email'),
            'participant_phone.regex' => __('portail.seminars.errors.phone'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return collect(['participant_name', 'participant_email', 'participant_phone'])
            ->mapWithKeys(fn (string $key) => [$key => mb_strtolower(__('portail.seminars.form.'.$key))])->all();
    }

    protected function getRedirectUrl(): string
    {
        $session = $this->route('session');

        return route('app.card', ['inscription' => $session instanceof SeminarSession ? $session->uuid : null]).'#inscription';
    }
}

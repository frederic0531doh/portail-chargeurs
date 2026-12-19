<?php

namespace App\Http\Requests\Shared;

use App\Actions\Account\CorrectUnverifiedEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/** Correction de l'e-mail avant sa vérification : même requête pour le web et l'API. */
class CorrectEmailRequest extends FormRequest
{
    protected $errorBag = CorrectUnverifiedEmail::ERROR_BAG;

    protected $redirectRoute = 'verification.notice';

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /** Exécuté avant la validation des champs. */
    public function authorize(): bool
    {
        CorrectUnverifiedEmail::ensureAllowed($this->user());

        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return CorrectUnverifiedEmail::rules($this->user());
    }
}

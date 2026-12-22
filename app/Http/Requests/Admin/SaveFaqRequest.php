<?php

namespace App\Http\Requests\Admin;

use App\Actions\Service\SaveFaq;
use Illuminate\Foundation\Http\FormRequest;

/** Question fréquente : règles du domaine. Les droits sont vérifiés par la route et l'action. */
class SaveFaqRequest extends FormRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return SaveFaq::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'question_fr' => 'question (français)', 'question_en' => 'question (anglais)',
            'answer_fr' => 'réponse (français)', 'answer_en' => 'réponse (anglais)',
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (array_keys(SaveFaq::rules()) as $field) {
            if (is_string($value = $this->input($field))) {
                $this->merge([$field => trim($value) === '' ? null : trim($value)]);
            }
        }
    }
}

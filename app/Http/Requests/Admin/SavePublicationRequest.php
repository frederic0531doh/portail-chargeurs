<?php

namespace App\Http\Requests\Admin;

use App\Actions\Observatory\CreatePublication;
use App\Actions\Observatory\UpdatePublication;
use App\Http\Requests\Admin\Concerns\ExplainsDocumentUpload;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Publication de l'Observatoire : règles du domaine (CreatePublication avec son PDF, UpdatePublication sans fichier).
 * `is_public` : 1 « visible par les visiteurs », 0 « réservée aux chargeurs connectés ». Droits vérifiés par la route.
 */
class SavePublicationRequest extends FormRequest
{
    use ExplainsDocumentUpload;

    private const TEXTS = ['title_fr', 'title_en', 'summary_fr', 'summary_en', 'published_at'];

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return $this->route('publication') ? UpdatePublication::rules(partial: true) : CreatePublication::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'kind' => 'type', 'title_fr' => 'titre (français)', 'title_en' => 'titre (anglais)',
            'summary_fr' => 'résumé (français)', 'summary_en' => 'résumé (anglais)',
            'published_at' => 'date de publication', 'is_public' => 'visibilité', 'file' => 'fichier',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->fileMessages((int) config('portail.observatory.max_kb'));
    }

    /** @return array<string, mixed> champs pour l'action, fichier compris à la création */
    public function publication(): array
    {
        return $this->validated();
    }

    protected function prepareForValidation(): void
    {
        foreach (self::TEXTS as $field) {
            if (is_string($value = $this->input($field))) {
                $this->merge([$field => trim($value) === '' ? null : trim($value)]);
            }
        }
    }
}

<?php

namespace App\Http\Requests\Admin;

use App\Actions\Document\CreateDocument;
use App\Actions\Document\UpdateDocument;
use App\Http\Requests\Admin\Concerns\ExplainsDocumentUpload;
use App\Models\Service;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Document : règles du domaine (CreateDocument, UpdateDocument). La fiche est choisie par son `slug` (`service`, vide :
 * aucune fiche), jamais par son identifiant. Les droits sont vérifiés par la route et l'action.
 */
class SaveDocumentRequest extends FormRequest
{
    use ExplainsDocumentUpload;

    private const TEXTS = ['title_fr', 'title_en'];

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $rules = $this->route('document') ? UpdateDocument::rules(partial: true) : CreateDocument::rules();

        return [
            ...Arr::except($rules, 'service_id'),
            'service' => ['nullable', 'string', Rule::exists('services', 'slug')],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['kind' => 'type', 'title_fr' => 'titre (français)', 'title_en' => 'titre (anglais)', 'service' => 'fiche service', 'file' => 'fichier'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->fileMessages();
    }

    /**
     * Champs pour l'action : `service_id` d'après la fiche choisie, fichier compris à la création.
     *
     * @return array<string, mixed>
     */
    public function document(): array
    {
        $data = Arr::except($this->validated(), 'service');

        if ($this->has('service')) {
            $slug = $this->validated('service');
            $data['service_id'] = $slug === null ? null : Service::query()->where('slug', $slug)->value('id');
        }

        return $data;
    }

    /** Espaces de début et de fin retirés ; un champ vide devient inconnu (« À fournir » en anglais, aucune fiche). */
    protected function prepareForValidation(): void
    {
        foreach ([...self::TEXTS, 'service'] as $field) {
            if (is_string($value = $this->input($field))) {
                $this->merge([$field => trim($value) === '' ? null : trim($value)]);
            }
        }
    }
}

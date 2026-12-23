<?php

namespace App\Actions\Document\Concerns;

use App\Enums\DocumentKind;
use App\Rules\PublicDocumentFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Règles communes à CreateDocument, UpdateDocument et ReplaceDocumentFile. Aucun texte écrit à la place de l'OIC. */
trait ValidatesDocument
{
    /**
     * @param  bool  $partial  modification : seuls les champs présents sont validés, sans fichier
     * @return array<string, array<int, mixed>>
     */
    public static function rules(bool $partial = false): array
    {
        $presence = $partial ? ['sometimes'] : [];
        $rules = [
            'title_fr' => [...$presence, 'required', 'string', 'max:255'],
            'title_en' => [...$presence, 'nullable', 'string', 'max:255'],
            'kind' => [...$presence, 'required', Rule::enum(DocumentKind::class)],
            'service_id' => [...$presence, 'nullable', 'integer', Rule::exists('services', 'id')],
        ];

        return $partial ? $rules : [...$rules, ...self::fileRules()];
    }

    /**
     * PDF, Word ou Excel, type lu dans le contenu, `portail.documents.max_kb` au plus.
     *
     * @return array<string, list<mixed>>
     */
    public static function fileRules(): array
    {
        return ['file' => ['bail', 'required', 'file', 'max:'.config('portail.documents.max_kb'), new PublicDocumentFile]];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(array $data, bool $partial): array
    {
        $rules = self::rules($partial);

        return Validator::make(Arr::only($data, array_keys($rules)), $rules)->validate();
    }
}

<?php

namespace App\Actions\Observatory\Concerns;

use App\Enums\PublicationKind;
use App\Rules\PdfDocument;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Règles communes aux actions des publications. Aucun texte écrit à la place de l'OIC. */
trait ValidatesPublication
{
    /**
     * @param  bool  $partial  modification : seuls les champs présents sont validés, sans fichier
     * @return array<string, array<int, mixed>>
     */
    public static function rules(bool $partial = false): array
    {
        $presence = $partial ? ['sometimes'] : [];
        $rules = [
            'kind' => [...$presence, 'required', Rule::enum(PublicationKind::class)],
            'title_fr' => [...$presence, 'required', 'string', 'max:255'],
            'title_en' => [...$presence, 'nullable', 'string', 'max:255'],
            'summary_fr' => [...$presence, 'nullable', 'string', 'max:5000'],
            'summary_en' => [...$presence, 'nullable', 'string', 'max:5000'],
            'published_at' => [...$presence, 'nullable', 'date', 'after_or_equal:2000-01-01', 'before:2038-01-01'],
            'is_public' => [...$presence, 'boolean'],
        ];

        return $partial ? $rules : [...$rules, ...self::fileRules()];
    }

    /**
     * PDF, type lu dans le contenu, `portail.observatory.max_kb` au plus.
     *
     * @return array<string, list<mixed>>
     */
    public static function fileRules(): array
    {
        return ['file' => ['bail', 'required', 'file', 'max:'.config('portail.observatory.max_kb'), new PdfDocument]];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(array $data, bool $partial): array
    {
        $rules = self::rules($partial);
        $data = array_map(fn ($value) => is_string($value) && trim($value) === '' ? null : $value, Arr::only($data, array_keys($rules)));
        $validated = Validator::make($data, $rules)->validate();

        if (isset($validated['published_at'])) {
            $validated['published_at'] = CarbonImmutable::parse($validated['published_at'], config('portail.timezone'))->utc();
        }

        if (array_key_exists('is_public', $validated)) {
            $validated['is_public'] = (bool) $validated['is_public'];
        }

        return $validated;
    }
}

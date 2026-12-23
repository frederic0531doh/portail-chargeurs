<?php

namespace App\Http\Requests\Admin;

use App\Actions\Observatory\SaveIndicator;
use App\Support\Observatory\IndicatorFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valeur d'un indicateur : saisie mise en forme comme dans l'action (IndicatorFields::normalize() : « 1 250,5 »,
 * libellé du mode), puis règles du domaine. L'action refait tout, dont le contrôle du doublon.
 */
class SaveIndicatorRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return SaveIndicator::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'mode' => 'mode', 'key' => 'clé', 'label_fr' => 'libellé (français)', 'label_en' => 'libellé (anglais)',
            'unit' => 'unité', 'period' => 'période', 'value' => 'valeur', 'source' => 'source',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return IndicatorFields::messages();
    }

    /** @return array<string, mixed> */
    public function indicator(): array
    {
        return $this->validated() + array_fill_keys(IndicatorFields::FIELDS, null);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(IndicatorFields::normalize($this->only(IndicatorFields::FIELDS)));
    }
}

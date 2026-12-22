<?php

namespace App\Http\Requests\Admin;

use App\Actions\Service\UpdateService;
use App\Models\Service;
use App\Support\Admin\ServiceSheet;
use Illuminate\Foundation\Http\FormRequest;

/** Textes et réglages d'une fiche service : règles du domaine. Les droits sont vérifiés par la route et l'action. */
class UpdateServiceRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $service = $this->route('service');

        return UpdateService::rules($service instanceof Service ? $service : null);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $attributes = ['fee_note' => 'frais', 'delay_note' => 'délai', 'requires_account' => 'compte requis', 'icon' => 'icône', 'cover_path' => 'image de couverture'];

        foreach (ServiceSheet::TEXTS as $field => $label) {
            $attributes[$field.'_fr'] = mb_strtolower($label).' (français)';
            $attributes[$field.'_en'] = mb_strtolower($label).' (anglais)';
        }

        return $attributes;
    }

    /** Espaces de début et de fin retirés ; un champ vide devient inconnu (« À fournir »). */
    protected function prepareForValidation(): void
    {
        foreach (array_keys(UpdateService::rules()) as $field) {
            if (is_string($value = $this->input($field))) {
                $this->merge([$field => trim($value) === '' ? null : trim($value)]);
            }
        }
    }
}

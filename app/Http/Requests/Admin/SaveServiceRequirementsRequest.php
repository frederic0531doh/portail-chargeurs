<?php

namespace App\Http\Requests\Admin;

use App\Actions\Service\SaveServiceRequirements;
use App\Http\Requests\Admin\Concerns\ValidatesServiceRows;
use Illuminate\Foundation\Http\FormRequest;

/** Pièces à fournir d'une fiche, liste complète : règles du domaine. Les droits sont vérifiés par la route et l'action. */
class SaveServiceRequirementsRequest extends FormRequest
{
    use ValidatesServiceRows;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return $this->rowRules('requirements', SaveServiceRequirements::rules());
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return $this->rowAttributes('requirements', [
            'label_fr' => 'libellé (français)', 'label_en' => 'libellé (anglais)', 'is_mandatory' => 'obligatoire',
        ]);
    }

    protected function prepareForValidation(): void
    {
        $this->trimRows('requirements');
    }
}

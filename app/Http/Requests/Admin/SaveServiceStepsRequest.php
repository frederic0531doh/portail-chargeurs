<?php

namespace App\Http\Requests\Admin;

use App\Actions\Service\SaveServiceSteps;
use App\Http\Requests\Admin\Concerns\ValidatesServiceRows;
use Illuminate\Foundation\Http\FormRequest;

/** Étapes d'une fiche, liste ordonnée complète : règles du domaine. Les droits sont vérifiés par la route et l'action. */
class SaveServiceStepsRequest extends FormRequest
{
    use ValidatesServiceRows;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return $this->rowRules('steps', SaveServiceSteps::rules());
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return $this->rowAttributes('steps', [
            'title_fr' => 'titre (français)', 'title_en' => 'titre (anglais)',
            'text_fr' => 'précisions (français)', 'text_en' => 'précisions (anglais)',
            'requires_account' => 'compte requis',
        ]);
    }

    protected function prepareForValidation(): void
    {
        $this->trimRows('steps');
    }
}

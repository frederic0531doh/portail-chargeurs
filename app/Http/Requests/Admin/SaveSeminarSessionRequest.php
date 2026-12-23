<?php

namespace App\Http\Requests\Admin;

use App\Actions\Seminar\CreateSeminarSession;
use App\Actions\Seminar\UpdateSeminarSession;
use App\Http\Requests\Admin\Concerns\NormalizesAdminInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Session de formation : règles du domaine (CreateSeminarSession, UpdateSeminarSession), que l'action refait avec la
 * période et la capacité. Dates saisies à l'heure d'Abidjan, lues par l'action. Les droits sont vérifiés par la route.
 */
class SaveSeminarSessionRequest extends FormRequest
{
    use NormalizesAdminInput;

    private const TEXTS = ['title_fr', 'title_en', 'description_fr', 'description_en', 'city', 'venue', 'starts_at', 'ends_at'];

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return $this->route('session') ? UpdateSeminarSession::rules(partial: true) : CreateSeminarSession::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'kind' => 'type', 'title_fr' => 'titre (français)', 'title_en' => 'titre (anglais)',
            'description_fr' => 'description (français)', 'description_en' => 'description (anglais)',
            'city' => 'ville', 'venue' => 'lieu', 'starts_at' => 'début', 'ends_at' => 'fin', 'capacity' => 'capacité', 'fee_xof' => 'tarif',
        ];
    }

    /** @return array<string, mixed> champs pour l'action */
    public function sessionData(): array
    {
        return $this->validated();
    }

    /** Espaces retirés ; un champ vide devient inconnu (capacité non comptée, tarif [à fournir]). « 25 000 » est accepté. */
    protected function prepareForValidation(): void
    {
        foreach (self::TEXTS as $field) {
            if (is_string($value = $this->input($field))) {
                $this->merge([$field => trim($value) === '' ? null : trim($value)]);
            }
        }

        $this->normalizeIntegers(['capacity', 'fee_xof']);
    }
}

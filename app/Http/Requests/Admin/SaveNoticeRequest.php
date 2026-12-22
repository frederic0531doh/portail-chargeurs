<?php

namespace App\Http\Requests\Admin;

use App\Actions\Notice\CreateNotice;
use App\Actions\Notice\UpdateNotice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Avis et informations : règles du domaine (CreateNotice, UpdateNotice). La période complète est contrôlée par l'action.
 * Les droits sont vérifiés par la route et l'action.
 */
class SaveNoticeRequest extends FormRequest
{
    private const TEXTS = ['title_fr', 'title_en', 'body_fr', 'body_en'];

    private const DATES = ['starts_at', 'ends_at'];

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return $this->route('notice') ? UpdateNotice::rules(true) : CreateNotice::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'kind' => 'type',
            'title_fr' => 'titre (français)', 'title_en' => 'titre (anglais)',
            'body_fr' => 'texte (français)', 'body_en' => 'texte (anglais)',
            'starts_at' => 'début de validité', 'ends_at' => 'fin de validité',
        ];
    }

    /**
     * Champs validés, dates lues à l'heure d'Abidjan et passées en UTC (la base reste en UTC).
     *
     * @return array<string, mixed>
     */
    public function notice(): array
    {
        $data = $this->validated();

        foreach (self::DATES as $field) {
            if (is_string($data[$field] ?? null)) {
                $data[$field] = Carbon::parse($data[$field], config('portail.timezone'))->utc()->format('Y-m-d H:i:s');
            }
        }

        return $data;
    }

    /** Espaces de début et de fin retirés ; un champ vide devient inconnu (« À fournir » en anglais, sans date). */
    protected function prepareForValidation(): void
    {
        foreach ([...self::TEXTS, ...self::DATES] as $field) {
            if (is_string($value = $this->input($field))) {
                $this->merge([$field => trim($value) === '' ? null : trim($value)]);
            }
        }
    }
}

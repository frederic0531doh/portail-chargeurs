<?php

namespace App\Http\Requests\Admin;

use App\Actions\Field\UpdateEscortMission;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Équipe, départ et trajet d'une mission d'escorte. Le trajet se saisit une étape par ligne. Les droits sont vérifiés par
 * l'action métier.
 */
class UpdateEscortMissionRequest extends FormRequest
{
    /** Le formulaire est sur la fiche, avec d'autres : ses erreurs restent à part. */
    protected $errorBag = 'mission';

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return UpdateEscortMission::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['team_label' => 'équipe', 'departure_at' => 'départ', 'route' => 'trajet', 'route.*' => 'étape du trajet'];
    }

    /** @return array{team_label: ?string, departure_at: ?string, route: list<string>|null} */
    public function mission(): array
    {
        $data = $this->validated();

        return [
            'team_label' => is_string($data['team_label'] ?? null) && trim($data['team_label']) !== '' ? trim($data['team_label']) : null,
            'departure_at' => $data['departure_at'] ?? null,
            'route' => ($data['route'] ?? []) === [] ? null : array_values($data['route']),
        ];
    }

    protected function prepareForValidation(): void
    {
        $route = $this->input('route');

        if (is_string($route)) {
            $this->merge(['route' => array_values(array_filter(array_map('trim', preg_split('/\R/u', $route) ?: []), fn (string $step) => $step !== ''))]);
        }

        foreach (['team_label', 'departure_at'] as $field) {
            if ($this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }
    }
}

<?php

namespace App\Actions\Service;

use App\Actions\Service\Concerns\SavesOrderedItems;
use App\Exceptions\ActionRefused;
use App\Models\Service;
use App\Models\ServiceRequirement;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Pièces à fournir : la liste complète, dans l'ordre de création. Ligne avec `uuid` : modifiée ; sans `uuid` : ajoutée ;
 * pièce absente : retirée. `document_kind` ne se saisit jamais ici : une pièce qui en porte un est contrôlée à la
 * soumission (BSC) et reste verrouillée — ni retirée ni rendue facultative, seuls ses libellés changent.
 */
class SaveServiceRequirements
{
    use SavesOrderedItems;

    /** @return array<string, array<int, string>> règles d'une pièce (`requirements.*.<champ>`, plus `uuid` facultatif) */
    public static function rules(): array
    {
        return [
            'label_fr' => ['required', 'string', 'max:255'],
            'label_en' => ['nullable', 'string', 'max:255'],
            'is_mandatory' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @param  list<array{uuid?: string|null, label_fr: string, label_en?: string|null, is_mandatory?: bool}>  $requirements
     * @return bool faux si rien n'a changé
     *
     * @throws ActionRefused service.requirement_locked
     */
    public function handle(Service $service, User $by, mixed $requirements): bool
    {
        Gate::forUser($by)->authorize('update', $service);

        return $this->saveItems(
            $service, $by, $requirements, 'requirements', self::rules(), 'requirements',
            fn (array $values) => $values,
            function (ServiceRequirement $requirement, ?array $values) {
                if ($requirement->document_kind === null) {
                    return;
                }

                if ($values === null || ($requirement->is_mandatory && array_key_exists('is_mandatory', $values) && ! $values['is_mandatory'])) {
                    throw ActionRefused::because('service.requirement_locked', ['label' => $requirement->label_fr]);
                }
            },
            'service.requirements_updated',
        );
    }
}

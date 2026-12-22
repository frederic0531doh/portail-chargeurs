<?php

namespace App\Actions\Service;

use App\Actions\Service\Concerns\SavesOrderedItems;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Étapes « Comment l'obtenir » : la liste ordonnée complète. Ligne avec `uuid` : modifiée ; sans `uuid` : ajoutée ;
 * étape absente : retirée. Positions 1 à n dans l'ordre reçu.
 */
class SaveServiceSteps
{
    use SavesOrderedItems;

    /** @return array<string, array<int, string>> règles d'une étape (`steps.*.<champ>`, plus `uuid` facultatif) */
    public static function rules(): array
    {
        return [
            'title_fr' => ['required', 'string', 'max:255'],
            'title_en' => ['nullable', 'string', 'max:255'],
            'text_fr' => ['nullable', 'string', 'max:5000'],
            'text_en' => ['nullable', 'string', 'max:5000'],
            'requires_account' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @param  list<array{uuid?: string|null, title_fr: string, title_en?: string|null, text_fr?: string|null, text_en?: string|null, requires_account?: bool}>  $steps
     * @return bool faux si rien n'a changé
     */
    public function handle(Service $service, User $by, mixed $steps): bool
    {
        Gate::forUser($by)->authorize('update', $service);

        return $this->saveItems(
            $service, $by, $steps, 'steps', self::rules(), 'steps',
            fn (array $values, int $index) => [...$values, 'position' => $index + 1],
            fn () => null,
            'service.steps_updated',
        );
    }
}

<?php

namespace App\Actions\Service\Concerns;

use App\Models\Service;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Enregistre la liste complète des lignes d'une fiche (étapes, pièces) : une ligne avec `uuid` est modifiée, une
 * ligne sans `uuid` est ajoutée, une ligne absente est retirée. La fiche est verrouillée pendant l'enregistrement.
 */
trait SavesOrderedItems
{
    /**
     * @param  array<string, array<int, mixed>>  $itemRules  règles d'une ligne (sans `uuid`)
     * @param  string  $relation  relation de Service (`steps`, `requirements`), dans l'ordre d'affichage
     * @param  Closure(array<string, mixed>, int): array<string, mixed>  $attributes  colonnes d'une ligne, selon son rang
     * @param  Closure(Model, array<string, mixed>|null): void  $guard  contrôle d'une ligne existante (données nulles : retirée)
     * @return bool faux si rien n'a changé
     */
    private function saveItems(Service $service, User $by, mixed $items, string $key, array $itemRules, string $relation, Closure $attributes, Closure $guard, string $action): bool
    {
        $rules = [$key => ['present', 'array', 'list', 'max:50'], $key.'.*' => ['array'], $key.'.*.uuid' => ['nullable', 'string', 'uuid', 'distinct:ignore_case']];

        foreach ($itemRules as $field => $fieldRules) {
            $rules[$key.'.*.'.$field] = $fieldRules;
        }

        $items = Validator::make([$key => $items], $rules)->validate()[$key];

        return DB::transaction(function () use ($service, $by, $items, $key, $itemRules, $relation, $attributes, $guard, $action) {
            Service::query()->lockForUpdate()->findOrFail($service->getKey());

            /** @var Collection<int, Model> $existing */
            $existing = $service->{$relation}()->get();
            $byUuid = $existing->keyBy(fn (Model $item) => strtolower($item->uuid));
            $kept = [];

            foreach ($items as $index => $item) {
                $uuid = isset($item['uuid']) ? strtolower($item['uuid']) : null;

                if ($uuid !== null && ! $byUuid->has($uuid)) {
                    throw ValidationException::withMessages([$key.'.'.$index.'.uuid' => __('domain.service_item_unknown')]);
                }

                $kept[$index] = $uuid;
            }

            $removed = $existing->reject(fn (Model $item) => in_array(strtolower($item->uuid), $kept, true));

            foreach ($removed as $item) {
                $guard($item, null);
            }

            $counts = ['added' => 0, 'updated' => 0, 'removed' => $removed->count()];

            foreach ($items as $index => $item) {
                $values = $attributes(Arr::only($item, array_keys($itemRules)), $index);
                $model = $kept[$index] !== null ? $byUuid->get($kept[$index]) : $service->{$relation}()->make();

                if ($model->exists) {
                    $guard($model, $values);
                }

                $model->fill($values);

                if (! $model->exists) {
                    $model->save();
                    $counts['added']++;
                } elseif ($model->isDirty()) {
                    $model->save();
                    $counts['updated']++;
                }

            }

            $removed->each->delete();
            $service->unsetRelation($relation);

            if (array_sum($counts) === 0) {
                return false;
            }

            $service->logActivity($action, [
                ...$counts,
                'before' => $existing->pluck('uuid')->all(),
                'after' => $service->{$relation}()->pluck('uuid')->all(),
            ], $by);

            return true;
        });
    }
}

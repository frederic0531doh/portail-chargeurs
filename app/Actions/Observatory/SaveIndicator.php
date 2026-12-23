<?php

namespace App\Actions\Observatory;

use App\Models\Indicator;
use App\Models\User;
use App\Support\Observatory\IndicatorFields;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Saisit (sans `$indicator`) ou modifie une valeur d'indicateur. Une valeur par `mode`, `key` et `period` : un doublon
 * est refusé sur `period`. Aucune valeur n'est saisie à la place de l'OIC.
 */
class SaveIndicator
{
    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return IndicatorFields::rules();
    }

    /** @param  array<string, mixed>  $data  champs de rules(), tous attendus ; les autres sont ignorés */
    public function handle(User $by, array $data, ?Indicator $indicator = null): Indicator
    {
        Gate::forUser($by)->authorize($indicator ? 'update' : 'create', $indicator ?? Indicator::class);
        $data = Validator::make(IndicatorFields::normalize($data), self::rules(), IndicatorFields::messages())->validate();
        $data += array_fill_keys(IndicatorFields::FIELDS, null);

        try {
            return DB::transaction(function () use ($by, $data, $indicator) {
                $duplicate = Indicator::query()->where(['mode' => $data['mode'], 'key' => $data['key'], 'period' => $data['period']])
                    ->when($indicator, fn ($query) => $query->whereKeyNot($indicator->getKey()))->exists();

                if ($duplicate) {
                    throw ValidationException::withMessages(['period' => __('domain.indicator_exists')]);
                }

                $indicator ??= new Indicator;
                $creating = ! $indicator->exists;
                $indicator->fill($data);
                $fields = array_keys($indicator->getDirty());

                if (! $creating && $fields === []) {
                    return $indicator;
                }

                $indicator->save();
                $indicator->logActivity($creating ? 'indicator.created' : 'indicator.updated', [
                    'mode' => $indicator->mode->value,
                    'key' => $indicator->key,
                    'period' => $indicator->period,
                    ...($creating ? [] : ['fields' => $fields]),
                ], $by);

                return $indicator;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['period' => __('domain.indicator_exists')]); // saisie simultanée
        }
    }
}

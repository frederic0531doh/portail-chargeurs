<?php

namespace App\Actions\Seminar\Concerns;

use App\Enums\SeminarKind;
use App\Models\SeminarSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Règles communes à CreateSeminarSession et UpdateSeminarSession. Aucune session n'est écrite à la place de l'OIC. */
trait ValidatesSeminarSession
{
    /**
     * @param  bool  $partial  modification : seuls les champs présents sont validés
     * @return array<string, array<int, mixed>>
     */
    public static function rules(bool $partial = false): array
    {
        $presence = $partial ? ['sometimes'] : [];
        $date = ['date', 'after_or_equal:2000-01-01', 'before:2038-01-01'];

        return [
            'kind' => [...$presence, 'required', Rule::enum(SeminarKind::class)],
            'title_fr' => [...$presence, 'required', 'string', 'max:255'],
            'title_en' => [...$presence, 'nullable', 'string', 'max:255'],
            'description_fr' => [...$presence, 'nullable', 'string', 'max:10000'],
            'description_en' => [...$presence, 'nullable', 'string', 'max:10000'],
            'city' => [...$presence, 'required', 'string', 'max:100'],
            'venue' => [...$presence, 'nullable', 'string', 'max:255'],
            'starts_at' => [...$presence, 'required', ...$date],
            'ends_at' => [...$presence, 'nullable', ...$date],
            'capacity' => [...$presence, 'nullable', 'integer', 'min:1', 'max:'.config('portail.seminars.capacity_max')],
            'fee_xof' => [...$presence, 'nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }

    /**
     * Valide les champs, puis la période complète (champ saisi, sinon valeur actuelle) et la capacité, qui ne descend pas
     * sous le nombre d'inscrits. Dates sans fuseau : heure d'Abidjan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(array $data, bool $partial, ?SeminarSession $session = null): array
    {
        $data = Arr::only($data, array_keys(self::rules()));
        $data = array_map(fn ($value) => is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value), $data);

        $validator = Validator::make($data, self::rules($partial));
        $validator->after(function ($validator) use ($data, $session) {
            $starts = array_key_exists('starts_at', $data) ? $data['starts_at'] : $session?->starts_at;
            $ends = array_key_exists('ends_at', $data) ? $data['ends_at'] : $session?->ends_at;

            if (! $validator->errors()->hasAny(['starts_at', 'ends_at']) && filled($starts) && filled($ends)
                && self::moment($ends)->lessThanOrEqualTo(self::moment($starts))) {
                $validator->errors()->add('ends_at', __('domain.seminar_ends_before_start'));
            }

            if ($session && isset($data['capacity']) && ! $validator->errors()->has('capacity')) {
                $taken = $session->activeRegistrations()->count();

                if ($data['capacity'] < $taken) {
                    $validator->errors()->add('capacity', __('domain.seminar_capacity_below', ['count' => $taken]));
                }
            }
        });

        $validated = $validator->validate();

        foreach (['starts_at', 'ends_at'] as $field) {
            if (isset($validated[$field])) {
                $validated[$field] = self::moment($validated[$field])->utc();
            }
        }

        return $validated;
    }

    private static function moment(mixed $value): CarbonImmutable
    {
        return $value instanceof \DateTimeInterface
            ? CarbonImmutable::instance($value)
            : CarbonImmutable::parse((string) $value, config('portail.timezone'));
    }
}

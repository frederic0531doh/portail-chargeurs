<?php

namespace App\Actions\Notice\Concerns;

use App\Enums\NoticeKind;
use App\Models\Notice;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Règles communes à CreateNotice et UpdateNotice. Texte brut ; aucun avis n'est écrit à la place de l'OIC. */
trait ValidatesNotice
{
    /**
     * @param  bool  $partial  modification : seuls les champs présents sont validés (avec les dates actuelles)
     * @return array<string, array<int, mixed>>
     */
    public static function rules(bool $partial = false): array
    {
        $presence = $partial ? ['sometimes'] : [];

        return [
            'kind' => [...$presence, 'required', Rule::enum(NoticeKind::class)],
            'title_fr' => [...$presence, 'required', 'string', 'max:255'],
            'title_en' => [...$presence, 'nullable', 'string', 'max:255'],
            'body_fr' => [...$presence, 'required', 'string', 'max:10000'],
            'body_en' => [...$presence, 'nullable', 'string', 'max:10000'],
            'starts_at' => [...$presence, 'nullable', 'date'],
            'ends_at' => [...$presence, 'nullable', 'date'],
        ];
    }

    /**
     * Valide les champs, puis la période complète (champ saisi, sinon valeur actuelle de l'avis) : `ends_at` strictement
     * après `starts_at` quand les deux existent.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(array $data, bool $partial, ?Notice $notice = null): array
    {
        $data = Arr::only($data, array_keys(self::rules()));
        $period = [
            'starts_at' => array_key_exists('starts_at', $data) ? $data['starts_at'] : $notice?->starts_at?->toIso8601String(),
            'ends_at' => array_key_exists('ends_at', $data) ? $data['ends_at'] : $notice?->ends_at?->toIso8601String(),
        ];

        $validator = Validator::make($data, self::rules($partial));
        $validator->after(function ($validator) use ($period) {
            if ($validator->errors()->hasAny(['starts_at', 'ends_at']) || blank($period['starts_at']) || blank($period['ends_at'])) {
                return;
            }

            if (Carbon::parse($period['ends_at'])->lessThanOrEqualTo(Carbon::parse($period['starts_at']))) {
                $validator->errors()->add('ends_at', __('domain.notice_ends_before_start'));
            }
        });

        return $validator->validate();
    }
}

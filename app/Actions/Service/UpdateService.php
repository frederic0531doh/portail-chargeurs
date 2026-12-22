<?php

namespace App\Actions\Service;

use App\Models\Service;
use App\Models\User;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Textes et réglages d'une fiche. Les 12 fiches sont fixes : `slug`, `code` et `category` ne se modifient jamais, la
 * position et la publication ont leurs actions. Champs absents : inchangés. Aucun texte n'est écrit à la place de l'OIC.
 */
class UpdateService
{
    /** Clés de <x-portail.icon> réservées aux 12 services. */
    public const ICONS = ['bsc', 'dut', 'fret', 'geo', 'parc', 'erd', 'transit', 'esc', 'carte', 'sysanev', 'form', 'otl'];

    /** Champs dont la valeur avant et après est journalisée (aucun texte de fiche). */
    private const LOGGED_VALUES = ['requires_account', 'icon', 'cover_path'];

    /** @return array<string, array<int, mixed>> */
    public static function rules(?Service $service = null): array
    {
        $text = fn (int $max, bool $required = false) => ['sometimes', $required ? 'required' : 'nullable', 'string', 'max:'.$max];

        return [
            'title_fr' => $text(255, true),
            'title_en' => $text(255),
            'summary_fr' => $text(2000),
            'summary_en' => $text(2000),
            'body_fr' => $text(20000),
            'body_en' => $text(20000),
            'audience_fr' => $text(2000),
            'audience_en' => $text(2000),
            'access_note_fr' => $text(255),
            'access_note_en' => $text(255),
            'fee_note' => $text(255),
            'delay_note' => $text(255),
            'requires_account' => ['sometimes', 'boolean'],
            'icon' => ['sometimes', 'required', 'string', Rule::in(array_values(array_unique([...self::ICONS, ...array_filter([$service?->icon])])))],
            'cover_path' => ['bail', ...$text(255), 'not_regex:/(^[\/\\\\])|(\.\.)|\\\\/', self::existingCover()],
        ];
    }

    /**
     * @param  array<string, mixed>  $data  champs de rules() ; les autres (dont `slug`, `code`, `category`) sont ignorés
     * @return bool faux si rien n'a changé
     */
    public function handle(Service $service, User $by, array $data): bool
    {
        Gate::forUser($by)->authorize('update', $service);
        $data = Validator::make(Arr::only($data, array_keys(self::rules())), self::rules($service))->validate();

        return DB::transaction(function () use ($service, $by, $data) {
            $service->fill($data);
            $fields = array_keys($service->getDirty());

            if ($fields === []) {
                return false;
            }

            $logged = array_values(array_intersect(self::LOGGED_VALUES, $fields));
            $changes = ['fields' => $fields];

            if ($logged !== []) {
                $changes['before'] = Arr::only($service->getOriginal(), $logged);
                $changes['after'] = $service->only($logged);
            }

            $service->save();
            $service->logActivity('service.updated', $changes, $by);

            return true;
        });
    }

    /** Fichier déjà présent sur le disque `public` : le dépôt relève du module Documents. */
    private static function existingCover(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (is_string($value) && $value !== '' && ! Storage::disk('public')->exists($value)) {
                $fail(__('domain.service_cover_missing'));
            }
        };
    }
}

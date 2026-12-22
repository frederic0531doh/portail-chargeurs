<?php

namespace App\Actions\Service;

use App\Models\Faq;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Crée ou modifie une question fréquente. Son groupe (une fiche, ou les questions générales) est fixé à la création ;
 * une nouvelle question est masquée et placée à la suite de son groupe. La publication a ses actions (PublishFaq).
 */
class SaveFaq
{
    /** @return array<string, array<int, string>> */
    public static function rules(): array
    {
        return [
            'question_fr' => ['required', 'string', 'max:255'],
            'question_en' => ['nullable', 'string', 'max:255'],
            'answer_fr' => ['required', 'string', 'max:10000'],
            'answer_en' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /**
     * @param  Faq|null  $faq  null : nouvelle question
     * @param  array<string, mixed>  $data  champs de rules()
     * @param  Service|null  $service  fiche d'une nouvelle question ; null : question générale. Ignoré en modification.
     * @return Faq création : `wasRecentlyCreated` vrai ; modification : `wasChanged()` vrai si la question a été
     *             enregistrée, faux si rien n'a changé (les modifications non enregistrées du modèle passé sont abandonnées)
     */
    public function handle(?Faq $faq, User $by, array $data, ?Service $service = null): Faq
    {
        Gate::forUser($by)->authorize('update', $faq ? Service::class : ($service ?? Service::class));
        $data = Validator::make(Arr::only($data, array_keys(self::rules())), self::rules())->validate();

        return DB::transaction(function () use ($faq, $by, $data, $service) {
            $creating = $faq === null;

            if ($creating) {
                $serviceId = $service?->getKey();
                $faq = new Faq([
                    'service_id' => $serviceId,
                    'position' => (int) Faq::query()->where('service_id', $serviceId)->lockForUpdate()->max('position') + 1,
                    'is_published' => false,
                ]);
            }

            $faq->fill($data);
            $fields = array_keys(Arr::only($faq->getDirty(), array_keys(self::rules())));

            if (! $creating && $fields === []) {
                return $faq->discardChanges(); // wasChanged() : faux
            }

            $faq->save();
            $faq->logActivity('faq.saved', ['created' => $creating, 'fields' => $fields], $by);

            return $creating ? $faq->refresh() : $faq;
        });
    }
}

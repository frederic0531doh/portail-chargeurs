<?php

namespace App\Actions\Service;

use App\Actions\Service\Concerns\OrdersCompleteList;
use App\Models\ActivityLog;
use App\Models\Faq;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Ordre des questions d'une fiche, ou des questions générales : la liste complète des `uuid` ; positions 1 à n. */
class ReorderFaqs
{
    use OrdersCompleteList;

    /**
     * @param  Service|null  $service  null : questions générales
     * @param  list<string>  $uuids  `uuid` de toutes les questions du groupe, dans le nouvel ordre
     * @return bool faux si l'ordre n'a pas changé
     */
    public function handle(?Service $service, User $by, mixed $uuids): bool
    {
        Gate::forUser($by)->authorize('reorder', Service::class);

        return DB::transaction(function () use ($service, $by, $uuids) {
            $faqs = Faq::query()->where('service_id', $service?->getKey())->orderBy('position')->orderBy('id')->lockForUpdate()->get();
            $order = $this->completeOrder($uuids, $faqs->pluck('uuid')->all());
            $byUuid = $faqs->keyBy(fn (Faq $faq) => strtolower($faq->uuid));
            $changed = false;

            foreach ($order as $index => $uuid) {
                $faq = $byUuid->get($uuid);

                if ($faq->position !== $index + 1) {
                    $faq->forceFill(['position' => $index + 1])->save();
                    $changed = true;
                }
            }

            $before = $faqs->pluck('uuid')->all();
            $after = array_map(fn (string $uuid) => $byUuid->get($uuid)->uuid, $order);

            if (! $changed && $before === $after) {
                return false;
            }

            ActivityLog::record('faqs.reordered', $service, ['service' => $service?->slug, 'before' => $before, 'after' => $after], $by);

            return true;
        });
    }
}

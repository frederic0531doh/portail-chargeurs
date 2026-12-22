<?php

namespace App\Actions\Service;

use App\Actions\Service\Concerns\OrdersCompleteList;
use App\Models\ActivityLog;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Ordre des fiches sur le portail : la liste complète des `uuid`, sans doublon ; positions 1 à n. */
class ReorderServices
{
    use OrdersCompleteList;

    /**
     * @param  list<string>  $uuids  `uuid` de toutes les fiches, dans le nouvel ordre
     * @return bool faux si l'ordre n'a pas changé
     */
    public function handle(User $by, mixed $uuids): bool
    {
        Gate::forUser($by)->authorize('reorder', Service::class);

        return DB::transaction(function () use ($by, $uuids) {
            $services = Service::query()->orderBy('position')->orderBy('id')->lockForUpdate()->get();
            $order = $this->completeOrder($uuids, $services->pluck('uuid')->all());
            $byUuid = $services->keyBy(fn (Service $service) => strtolower($service->uuid));
            $changed = false;

            foreach ($order as $index => $uuid) {
                $service = $byUuid->get($uuid);

                if ($service->position !== $index + 1) {
                    $service->forceFill(['position' => $index + 1])->save();
                    $changed = true;
                }
            }

            $before = $services->pluck('slug')->all();
            $after = array_map(fn (string $uuid) => $byUuid->get($uuid)->slug, $order);

            if (! $changed && $before === $after) {
                return false;
            }

            ActivityLog::record('services.reordered', null, ['before' => $before, 'after' => $after], $by);

            return true;
        });
    }
}

<?php

namespace App\Actions\Observatory;

use App\Exceptions\ActionRefused;
use App\Models\ActivityLog;
use App\Models\Indicator;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Second temps de l'import CSV : enregistre les lignes valides de l'aperçu, et elles seules. Si une valeur a changé
 * depuis l'aperçu (ou a été créée entre-temps), rien n'est écrit. Un aperçu sert une fois, pour l'agent qui l'a demandé.
 */
class ApplyIndicatorImport
{
    /** @return array{created: int, replaced: int} */
    public function handle(User $by, string $token): array
    {
        Gate::forUser($by)->authorize('import', Indicator::class);
        $key = PreviewIndicatorImport::CACHE_PREFIX.$token;
        $stored = Cache::get($key);

        if (! is_array($stored) || ($stored['user_id'] ?? null) !== $by->getKey()) {
            throw ActionRefused::because('observatory.import_expired');
        }

        $count = DB::transaction(function () use ($stored, $by) {
            $count = ['created' => 0, 'replaced' => 0];

            foreach ($stored['rows'] as $row) {
                $indicator = Indicator::query()->where(Arr::only($row, ['mode', 'key', 'period']))->lockForUpdate()->first();
                $current = $indicator ? Indicator::normalizeValue((string) $indicator->getRawOriginal('value')) : null;

                if ($current !== $row['previous']) {
                    throw ActionRefused::because('observatory.import_outdated');
                }

                ($indicator ?? new Indicator)->fill(Arr::only($row, ['mode', 'key', 'label_fr', 'label_en', 'unit', 'period', 'value', 'source']))->save();
                $count[$indicator ? 'replaced' : 'created']++;
            }

            ActivityLog::record('indicators.imported', changes: [...$count, 'errors' => (int) ($stored['errors'] ?? 0)], by: $by);

            return $count;
        });

        Cache::forget($key);

        return $count;
    }
}

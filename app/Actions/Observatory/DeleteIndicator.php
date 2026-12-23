<?php

namespace App\Actions\Observatory;

use App\Models\Indicator;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Supprime une valeur d'indicateur (définitivement : elle se resaisit), avec une trace au journal. */
class DeleteIndicator
{
    public function handle(Indicator $indicator, User $by): void
    {
        Gate::forUser($by)->authorize('delete', $indicator);

        DB::transaction(function () use ($indicator, $by) {
            $indicator->logActivity('indicator.deleted', [
                'mode' => $indicator->mode->value,
                'key' => $indicator->key,
                'period' => $indicator->period,
            ], $by);
            $indicator->delete();
        });
    }
}

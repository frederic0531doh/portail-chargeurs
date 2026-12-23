<?php

namespace App\Actions\Observatory;

use App\Actions\Observatory\Concerns\LocksPublication;
use App\Models\ObservatoryPublication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Retire une publication (`deleted_at`), publiée ou non : elle disparaît et son adresse répond 404. Le fichier est
 * conservé sur le disque privé (retrait réversible par l'équipe technique) ; sa purge est à décider avec l'OIC.
 */
class DeletePublication
{
    use LocksPublication;

    public function handle(ObservatoryPublication $publication, User $by): void
    {
        Gate::forUser($by)->authorize('delete', $publication);

        DB::transaction(function () use ($publication, $by) {
            $this->lock($publication);
            $wasPublished = (bool) $publication->is_published;
            $publication->delete();
            $publication->logActivity('observatory_publication.deleted', ['was_published' => $wasPublished], $by);
        });
    }
}

<?php

namespace App\Actions\Notice;

use App\Models\Notice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Retire un avis (`deleted_at`), publié ou non : il n'est plus lisible, les notifications déjà reçues restent. */
class DeleteNotice
{
    public function handle(Notice $notice, User $by): void
    {
        Gate::forUser($by)->authorize('delete', $notice);

        DB::transaction(function () use ($notice, $by) {
            $wasPublished = (bool) $notice->is_published;
            $notice->delete();
            $notice->logActivity('notice.deleted', ['was_published' => $wasPublished], $by);
        });
    }
}

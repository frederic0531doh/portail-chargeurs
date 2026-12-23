<?php

namespace App\Actions\Seminar;

use App\Actions\Seminar\Concerns\LocksSeminar;
use App\Models\SeminarSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Retire une session du calendrier : les inscriptions se ferment, celles déjà faites restent. Sans effet si elle n'est
 * pas publiée.
 */
class UnpublishSeminarSession
{
    use LocksSeminar;

    /** @return bool faux si la session n'était pas publiée */
    public function handle(SeminarSession $session, User $by): bool
    {
        Gate::forUser($by)->authorize('publish', $session);

        return DB::transaction(function () use ($session, $by) {
            $this->lockSession($session);

            if (! $session->is_published) {
                return false;
            }

            $session->forceFill(['is_published' => false])->save();
            $session->logActivity('seminar_session.unpublished', ['from' => 'published', 'to' => 'unpublished'], $by);

            return true;
        });
    }
}

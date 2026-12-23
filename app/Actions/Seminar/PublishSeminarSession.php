<?php

namespace App\Actions\Seminar;

use App\Actions\Seminar\Concerns\LocksSeminar;
use App\Exceptions\ActionRefused;
use App\Models\SeminarSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Publie une session au calendrier et ouvre ses inscriptions. Sans effet si elle est déjà publiée. */
class PublishSeminarSession
{
    use LocksSeminar;

    /**
     * @return bool faux si la session était déjà publiée
     *
     * @throws ActionRefused seminar.session_cancelled, seminar.session_undated, seminar.session_past
     */
    public function handle(SeminarSession $session, User $by): bool
    {
        Gate::forUser($by)->authorize('publish', $session);

        return DB::transaction(function () use ($session, $by) {
            $this->lockSession($session);

            if ($session->is_published) {
                return false;
            }

            match (true) {
                $session->isCancelled() => throw ActionRefused::because('seminar.session_cancelled'),
                $session->starts_at === null => throw ActionRefused::because('seminar.session_undated'),
                $session->hasStarted() => throw ActionRefused::because('seminar.session_past'),
                default => null,
            };

            $session->forceFill(['is_published' => true])->save();
            $session->logActivity('seminar_session.published', ['from' => 'unpublished', 'to' => 'published'], $by);

            return true;
        });
    }
}

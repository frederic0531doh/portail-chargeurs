<?php

namespace App\Actions\Seminar;

use App\Actions\Seminar\Concerns\LocksSeminar;
use App\Exceptions\ActionRefused;
use App\Models\SeminarSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Supprime une session créée par erreur (`deleted_at`) : jamais publiée, non annulée, sans aucune inscription (même
 * annulée). Une session publiée se retire ou s'annule.
 */
class DeleteSeminarSession
{
    use LocksSeminar;

    /** @throws ActionRefused seminar.session_published, seminar.session_cancelled, seminar.session_has_registrations */
    public function handle(SeminarSession $session, User $by): void
    {
        Gate::forUser($by)->authorize('delete', $session);

        DB::transaction(function () use ($session, $by) {
            $this->lockSession($session);

            match (true) {
                $session->trashed() => null,
                $session->is_published => throw ActionRefused::because('seminar.session_published'),
                $session->isCancelled() => throw ActionRefused::because('seminar.session_cancelled'),
                $session->registrations()->exists() => throw ActionRefused::because('seminar.session_has_registrations'),
                default => null,
            };

            if ($session->trashed()) {
                return;
            }

            $session->delete();
            $session->logActivity('seminar_session.deleted', [], $by);
        });
    }
}

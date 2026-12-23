<?php

namespace App\Actions\Seminar;

use App\Actions\Seminar\Concerns\LocksSeminar;
use App\Actions\Seminar\Concerns\ValidatesSeminarSession;
use App\Exceptions\ActionRefused;
use App\Models\SeminarSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Modifie une session, publiée ou non. Champs absents : inchangés. Une session annulée ne se modifie plus. La capacité
 * ne descend pas sous le nombre d'inscrits ; un tarif changé ne modifie pas les inscriptions déjà faites.
 */
class UpdateSeminarSession
{
    use LocksSeminar, ValidatesSeminarSession;

    /**
     * @param  array<string, mixed>  $data  champs de rules() ; les autres sont ignorés
     * @return bool faux si rien n'a changé
     */
    public function handle(SeminarSession $session, User $by, array $data): bool
    {
        Gate::forUser($by)->authorize('update', $session);

        return DB::transaction(function () use ($session, $by, $data) {
            $this->lockSession($session);

            if ($session->isCancelled()) {
                throw ActionRefused::because('seminar.session_cancelled');
            }

            $session->fill($this->validated($data, partial: true, session: $session));
            $fields = array_keys($session->getDirty());

            if ($fields === []) {
                return false;
            }

            $session->save();
            $session->logActivity('seminar_session.updated', ['fields' => $fields], $by);

            return true;
        });
    }
}

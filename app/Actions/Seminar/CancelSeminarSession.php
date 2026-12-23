<?php

namespace App\Actions\Seminar;

use App\Actions\Seminar\Concerns\LocksSeminar;
use App\Enums\SeminarRegistrationStatus;
use App\Events\SeminarRegistrationChanged;
use App\Exceptions\ActionRefused;
use App\Models\SeminarSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Annule une session avant son début, avec un motif communiqué aux inscrits : les inscriptions en attente ou confirmées
 * passent à `cancelled` (motif dans l'historique) et leurs inscrits sont prévenus. Définitif.
 */
class CancelSeminarSession
{
    use LocksSeminar;

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']];
    }

    /** @return int inscriptions annulées */
    public function handle(SeminarSession $session, User $by, ?string $reason): int
    {
        Gate::forUser($by)->authorize('cancel', $session);
        $reason = trim((string) $reason);
        Validator::make(['reason' => $reason], self::rules())->validate();

        return DB::transaction(function () use ($session, $by, $reason) {
            $this->lockSession($session);

            match (true) {
                $session->isCancelled() => throw ActionRefused::because('seminar.session_cancelled'),
                $session->hasStarted() => throw ActionRefused::because('seminar.session_started'),
                default => null,
            };

            $session->forceFill(['cancelled_at' => now(), 'cancellation_reason' => $reason])->save();
            $registrations = $session->registrations()
                ->whereIn('status', [SeminarRegistrationStatus::Pending, SeminarRegistrationStatus::Confirmed])
                ->lockForUpdate()->get();

            foreach ($registrations as $registration) {
                $registration->transitionTo(SeminarRegistrationStatus::Cancelled, $by, $reason, [
                    'cancelled_at' => now(),
                    'cancellation_reason' => $reason,
                ]);
                SeminarRegistrationChanged::dispatch($registration, SeminarRegistrationChanged::SESSION_CANCELLED, $reason);
            }

            $session->logActivity('seminar_session.cancelled', ['registrations' => $registrations->count()], $by);

            return $registrations->count();
        });
    }
}

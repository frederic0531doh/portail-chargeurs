<?php

namespace App\Actions\Seminar;

use App\Actions\Seminar\Concerns\LocksSeminar;
use App\Enums\SeminarRegistrationStatus;
use App\Events\SeminarRegistrationChanged;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\SeminarSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Présence saisie par l'agent après le début de la session : confirmed → attended, puis attestation préparée en file.
 * Une inscription déjà présente est laissée telle quelle ; une inscription d'une autre session ou non confirmée fait
 * refuser tout le lot.
 */
class RecordSeminarAttendance
{
    use LocksSeminar;

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'registrations' => ['required', 'array', 'min:1', 'max:'.config('portail.seminars.capacity_max')],
            'registrations.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    /**
     * @param  list<string>  $registrationUuids
     * @return int inscriptions passées à `attended`
     */
    public function handle(SeminarSession $session, User $agent, array $registrationUuids): int
    {
        Gate::forUser($agent)->authorize('recordAttendance', $session);
        Validator::make(['registrations' => $registrationUuids], self::rules())->validate();

        return DB::transaction(function () use ($session, $agent, $registrationUuids) {
            $this->lockSession($session);

            match (true) {
                $session->isCancelled() => throw ActionRefused::because('seminar.session_cancelled'),
                ! $session->hasStarted() => throw ActionRefused::because('seminar.session_not_started'),
                default => null,
            };

            $registrations = $session->registrations()->whereIn('uuid', $registrationUuids)->lockForUpdate()->get();

            if ($registrations->count() !== count($registrationUuids)) {
                throw ValidationException::withMessages(['registrations' => __('domain.seminar_registration_unknown')]);
            }

            $marked = 0;

            foreach ($registrations as $registration) {
                if ($registration->status === SeminarRegistrationStatus::Attended) {
                    continue;
                }

                if ($registration->status !== SeminarRegistrationStatus::Confirmed) {
                    throw new InvalidTransition($registration, $registration->status, SeminarRegistrationStatus::Attended);
                }

                $registration->transitionTo(SeminarRegistrationStatus::Attended, $agent, attributes: ['attended_at' => now()]);
                SeminarRegistrationChanged::dispatch($registration, SeminarRegistrationChanged::ATTENDED);
                $marked++;
            }

            $session->logActivity('seminar_session.attendance_recorded', ['count' => $marked], $agent);

            return $marked;
        });
    }
}

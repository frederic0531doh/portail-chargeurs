<?php

namespace App\Actions\Seminar;

use App\Actions\Seminar\Concerns\LocksSeminar;
use App\Events\SeminarRegistrationChanged;
use App\Exceptions\ActionRefused;
use App\Models\Organization;
use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use App\Models\User;
use App\Support\Reference;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Inscrit un participant au nom d'une structure (titulaire ou gestionnaire, structure vérifiée). La session est relue
 * sous verrou : places comptées sans surréservation, un même e-mail une seule fois par session. Inscription `pending`,
 * au tarif du moment (null : rien à payer en ligne).
 */
class RegisterSeminarParticipant
{
    use LocksSeminar;

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'participant_name' => ['required', 'string', 'max:255'],
            'participant_email' => ['required', 'string', 'email:rfc', 'max:255'],
            'participant_phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ().-]{6,30}$/'],
        ];
    }

    /** @param  array<string, mixed>  $data  champs de rules() ; les autres sont ignorés */
    public function handle(SeminarSession $session, Organization $organization, User $user, array $data): SeminarRegistration
    {
        Gate::forUser($user)->authorize('create', [SeminarRegistration::class, $organization]);
        $data = $this->validated($data);

        return DB::transaction(function () use ($session, $organization, $user, $data) {
            $this->lockSession($session);
            $organization = Organization::query()->lockForUpdate()->findOrFail($organization->getKey());
            Gate::forUser($user->fresh())->authorize('create', [SeminarRegistration::class, $organization]);

            if (! $session->acceptsRegistrations()) {
                throw ActionRefused::because('seminar.registration_closed');
            }

            if ($session->activeRegistrations()->where('participant_email', $data['participant_email'])->exists()) {
                throw ActionRefused::because('seminar.already_registered');
            }

            if ($session->capacity !== null && $session->activeRegistrations()->count() >= $session->capacity) {
                throw ActionRefused::because('seminar.full');
            }

            $registration = (new SeminarRegistration)->fill($data)->forceFill([
                'seminar_session_id' => $session->getKey(),
                'organization_id' => $organization->getKey(),
                'user_id' => $user->getKey(),
                'reference' => Reference::next('FORM'),
                'amount_xof' => $session->fee(),
            ]);
            $registration->save();
            $registration->logActivity('seminar_registration.registered', ['session' => $session->uuid, 'amount_xof' => $registration->amount_xof], $user);
            SeminarRegistrationChanged::dispatch($registration, SeminarRegistrationChanged::REGISTERED);

            return $registration->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{participant_name: string, participant_email: string, participant_phone: string|null}
     */
    private function validated(array $data): array
    {
        $data = array_map(fn ($value) => is_string($value) ? (Str::squish($value) ?: null) : $value, Arr::only($data, array_keys(self::rules())));
        $data = Validator::make($data, self::rules())->validate();
        $data['participant_email'] = Str::lower($data['participant_email']);
        $data['participant_phone'] ??= null;

        return $data;
    }
}

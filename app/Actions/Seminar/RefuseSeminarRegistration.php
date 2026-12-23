<?php

namespace App\Actions\Seminar;

use App\Actions\Seminar\Concerns\LocksSeminar;
use App\Enums\SeminarRegistrationStatus;
use App\Events\SeminarRegistrationChanged;
use App\Models\SeminarRegistration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * pending ou confirmed → cancelled (agent), avec un motif lu par le chargeur (`cancellation_reason`, et commentaire de
 * l'historique ; jamais dans le journal). La place est libérée. Remboursement d'une inscription payée : [à fournir].
 */
class RefuseSeminarRegistration
{
    use LocksSeminar;

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']];
    }

    public function handle(SeminarRegistration $registration, User $agent, ?string $reason): SeminarRegistration
    {
        return DB::transaction(function () use ($registration, $agent, $reason) {
            $this->lockRegistrationAs($agent, 'refuse', $registration);
            $reason = trim((string) $reason);
            Validator::make(['reason' => $reason], self::rules())->validate();

            $registration->transitionTo(SeminarRegistrationStatus::Cancelled, $agent, $reason, [
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);
            SeminarRegistrationChanged::dispatch($registration, SeminarRegistrationChanged::REFUSED, $reason);

            return $registration;
        });
    }
}

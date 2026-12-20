<?php

namespace App\Actions\Staff;

use App\Actions\Staff\Concerns\LocksStaff;
use App\Actions\Staff\Concerns\SendsActivationLink;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Renvoie son lien à un agent qui n'a pas encore choisi son mot de passe. Le lien précédent ne fonctionne plus. */
class SendStaffActivationLink
{
    use LocksStaff, SendsActivationLink;

    public function handle(User $agent, User $by): void
    {
        Gate::forUser($by)->authorize('sendActivationLink', $agent);

        DB::transaction(function () use ($agent, $by) {
            $this->lockAs($by, 'sendActivationLink', $agent);
            $agent->logActivity('staff.activation_link_sent', by: $by);
            $this->sendActivationLink($agent);
        });
    }
}

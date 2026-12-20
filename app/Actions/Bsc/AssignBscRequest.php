<?php

namespace App\Actions\Bsc;

use App\Actions\Bsc\Concerns\LocksBsc;
use App\Enums\BscStatus;
use App\Enums\StaffRole;
use App\Enums\UserType;
use App\Exceptions\ActionRefused;
use App\Models\BscRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Confie un dossier envoyé et pas encore clos à un instructeur. Ne change pas le statut. */
class AssignBscRequest
{
    use LocksBsc;

    /** Dossiers envoyés et pas encore clos. */
    public const OPEN = [BscStatus::Submitted, BscStatus::InReview, BscStatus::Incomplete, BscStatus::AwaitingPayment];

    /**
     * Agents actifs à qui un BSC peut être confié (liste de choix de l'administration, notifications).
     *
     * @return Builder<User>
     */
    public static function officers(): Builder
    {
        return User::query()->where(['type' => UserType::Staff, 'is_active' => true])
            ->whereHas('staffRoles', fn (Builder $query) => $query->whereIn('role', [StaffRole::BscOfficer, StaffRole::SuperAdmin]));
    }

    public function handle(BscRequest $bsc, User $by, User $agent): BscRequest
    {
        Gate::forUser($by)->authorize('assign', $bsc);

        if (! $agent->hasStaffRole(StaffRole::BscOfficer)) {
            throw ValidationException::withMessages(['agent' => __('domain.bsc_agent_invalid')]);
        }

        return DB::transaction(function () use ($bsc, $by, $agent) {
            $this->lock($bsc);

            if (! in_array($bsc->status, self::OPEN, true)) {
                throw ActionRefused::because('bsc.not_assignable', ['status' => $bsc->status->label()]);
            }

            if ($bsc->assigned_to !== $agent->getKey()) {
                $bsc->assignee()->associate($agent)->save();
                $bsc->logActivity('bsc_request.assigned', ['agent' => $agent->uuid], $by);
            }

            return $bsc;
        });
    }
}

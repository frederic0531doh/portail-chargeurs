<?php

namespace App\Actions\Field;

use App\Actions\Field\Concerns\LocksField;
use App\Enums\StaffRole;
use App\Enums\UserType;
use App\Exceptions\ActionRefused;
use App\Models\FieldRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Confie une demande envoyée et pas encore close à un agent de terrain. Ne change pas le statut. */
class AssignFieldRequest
{
    use LocksField;

    /**
     * Agents actifs à qui une demande de terrain peut être confiée (liste de choix de l'administration, notifications).
     *
     * @return Builder<User>
     */
    public static function officers(): Builder
    {
        return User::query()->where(['type' => UserType::Staff, 'is_active' => true])
            ->whereHas('staffRoles', fn (Builder $query) => $query->whereIn('role', [StaffRole::FieldOfficer, StaffRole::SuperAdmin]));
    }

    public function handle(FieldRequest $request, User $by, User $agent): FieldRequest
    {
        Gate::forUser($by)->authorize('assign', $request);

        if (! $agent->hasStaffRole(StaffRole::FieldOfficer)) {
            throw ValidationException::withMessages(['agent' => __('domain.field_request_agent_invalid')]);
        }

        return DB::transaction(function () use ($request, $by, $agent) {
            $this->lock($request);

            if (! in_array($request->status, FieldRequest::OPEN, true)) {
                throw ActionRefused::because('field_request.not_assignable', ['status' => $request->status->label()]);
            }

            if ($request->assigned_to !== $agent->getKey()) {
                $request->assignee()->associate($agent)->save();
                $request->logActivity('field_request.assigned', ['agent' => $agent->uuid], $by);
            }

            return $request;
        });
    }
}

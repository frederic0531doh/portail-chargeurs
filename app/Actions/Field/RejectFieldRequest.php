<?php

namespace App\Actions\Field;

use App\Actions\Field\Concerns\LocksField;
use App\Enums\FieldRequestStatus;
use App\Events\FieldRequestStatusChanged;
use App\Models\FieldRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** in_review → rejected, motif obligatoire et communiqué au chargeur. */
class RejectFieldRequest
{
    use LocksField;

    public function handle(FieldRequest $request, User $agent, string $reason): FieldRequest
    {
        Gate::forUser($agent)->authorize('reject', $request);
        $reason = $this->validReason($reason);

        return DB::transaction(function () use ($request, $agent, $reason) {
            $request->transitionTo(FieldRequestStatus::Rejected, $agent, $reason, ['rejection_reason' => $reason]);
            FieldRequestStatusChanged::dispatch($request, $reason);

            return $request;
        });
    }
}

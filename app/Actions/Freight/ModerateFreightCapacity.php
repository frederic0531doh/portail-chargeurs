<?php

namespace App\Actions\Freight;

use App\Actions\Freight\Concerns\LocksFreight;
use App\Enums\FreightCapacityStatus;
use App\Events\FreightCapacityStatusChanged;
use App\Exceptions\InvalidTransition;
use App\Models\FreightCapacity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** open → cancelled par un agent de l'OIC (modération). Le motif est communiqué au transporteur. */
class ModerateFreightCapacity
{
    use LocksFreight;

    public function handle(FreightCapacity $capacity, User $agent, string $reason): FreightCapacity
    {
        return DB::transaction(function () use ($capacity, $agent, $reason) {
            $this->lockAs($agent, 'moderate', $capacity);

            if ($capacity->status !== FreightCapacityStatus::Open) {
                throw new InvalidTransition($capacity, $capacity->status, FreightCapacityStatus::Cancelled);
            }

            $reason = Validator::make(['reason' => trim($reason)], ['reason' => ['required', 'string', 'max:2000']])->validate()['reason'];
            $capacity->transitionTo(FreightCapacityStatus::Cancelled, $agent, $reason, ['cancellation_reason' => $reason]);
            FreightCapacityStatusChanged::dispatch($capacity, FreightCapacityStatus::Open, $reason);

            return $capacity;
        });
    }
}

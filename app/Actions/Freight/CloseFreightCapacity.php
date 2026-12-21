<?php

namespace App\Actions\Freight;

use App\Actions\Freight\Concerns\LocksFreight;
use App\Enums\FreightCapacityStatus;
use App\Events\FreightCapacityStatusChanged;
use App\Models\FreightCapacity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** open → taken (transporteur) : les camions ne sont plus disponibles. */
class CloseFreightCapacity
{
    use LocksFreight;

    public function handle(FreightCapacity $capacity, User $user): FreightCapacity
    {
        return DB::transaction(function () use ($capacity, $user) {
            $this->lockAs($user, 'close', $capacity)->transitionTo(FreightCapacityStatus::Taken, $user);
            FreightCapacityStatusChanged::dispatch($capacity, FreightCapacityStatus::Open);

            return $capacity;
        });
    }
}

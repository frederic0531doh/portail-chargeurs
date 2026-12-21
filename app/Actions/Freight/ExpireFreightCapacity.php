<?php

namespace App\Actions\Freight;

use App\Actions\Freight\Concerns\LocksFreight;
use App\Enums\FreightCapacityStatus;
use App\Events\FreightCapacityStatusChanged;
use App\Models\FreightCapacity;
use Illuminate\Support\Facades\DB;

/**
 * open → expired (système), le lendemain du dernier jour de disponibilité (`available_to`, ou `available_from` sans date
 * de fin). Sans effet sinon : la commande planifiée peut repasser sans risque.
 */
class ExpireFreightCapacity
{
    use LocksFreight;

    public function handle(FreightCapacity $capacity): FreightCapacity
    {
        return DB::transaction(function () use ($capacity) {
            $this->lock($capacity);

            if ($capacity->status !== FreightCapacityStatus::Open || ! FreightCapacity::query()->whereKey($capacity->getKey())->past()->exists()) {
                return $capacity;
            }

            $capacity->transitionTo(FreightCapacityStatus::Expired);
            FreightCapacityStatusChanged::dispatch($capacity, FreightCapacityStatus::Open);

            return $capacity;
        });
    }
}

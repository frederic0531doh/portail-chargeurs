<?php

namespace App\Actions\Dut;

use App\Actions\Dut\Concerns\LocksDut;
use App\Enums\DutStatus;
use App\Events\DutStatusChanged;
use App\Models\DutDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** in_transit → delivered : arrivée du camion. */
class MarkDutDelivered
{
    use LocksDut;

    /** @param  User|null  $by  chargeur ; null : le système (suivi du convoi), sans contrôle de droit */
    public function handle(DutDocument $dut, ?User $by): DutDocument
    {
        return DB::transaction(function () use ($dut, $by) {
            $by ? $this->lockAs($by, 'track', $dut) : $this->lock($dut);
            $dut->transitionTo(DutStatus::Delivered, $by, attributes: ['arrived_at' => now()]);
            DutStatusChanged::dispatch($dut);

            return $dut;
        });
    }
}

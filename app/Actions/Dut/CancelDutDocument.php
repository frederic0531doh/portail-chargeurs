<?php

namespace App\Actions\Dut;

use App\Actions\Dut\Concerns\LocksDut;
use App\Enums\DutStatus;
use App\Events\DutStatusChanged;
use App\Models\DutDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** draft ou issued → cancelled (chargeur). Un transport parti ne s'annule plus. */
class CancelDutDocument
{
    use LocksDut;

    public function handle(DutDocument $dut, User $user): DutDocument
    {
        return DB::transaction(function () use ($dut, $user) {
            $this->lockAs($user, 'cancel', $dut)->transitionTo(DutStatus::Cancelled, $user);
            DutStatusChanged::dispatch($dut);

            return $dut;
        });
    }
}

<?php

namespace App\Actions\Dut;

use App\Actions\Dut\Concerns\LocksDut;
use App\Enums\DutStatus;
use App\Events\DutStatusChanged;
use App\Exceptions\InvalidTransition;
use App\Models\DutDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** issued → cancelled par un agent de l'OIC, à la demande du chargeur. Le motif lui est communiqué. */
class CancelDutOnRequest
{
    use LocksDut;

    public function handle(DutDocument $dut, User $agent, string $reason): DutDocument
    {
        return DB::transaction(function () use ($dut, $agent, $reason) {
            $this->lockAs($agent, 'cancelOnRequest', $dut);

            if ($dut->status !== DutStatus::Issued) {
                throw new InvalidTransition($dut, $dut->status, DutStatus::Cancelled);
            }

            $reason = Validator::make(['reason' => trim($reason)], ['reason' => ['required', 'string', 'max:2000']])->validate()['reason'];
            $dut->transitionTo(DutStatus::Cancelled, $agent, $reason, ['cancellation_reason' => $reason]);
            DutStatusChanged::dispatch($dut, $reason);

            return $dut;
        });
    }
}

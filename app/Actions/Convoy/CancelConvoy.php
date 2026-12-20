<?php

namespace App\Actions\Convoy;

use App\Actions\Convoy\Concerns\LocksConvoy;
use App\Enums\ConvoyStatus;
use App\Events\ConvoyStatusChanged;
use App\Models\Convoy;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** planned → cancelled. Les DUT sont détachés : ils peuvent rejoindre un autre convoi ; le véhicule aussi. */
class CancelConvoy
{
    use LocksConvoy;

    public function handle(Convoy $convoy, User $by): Convoy
    {
        return DB::transaction(function () use ($convoy, $by) {
            $this->lockAs($by, 'track', $convoy);
            $convoy->transitionTo(ConvoyStatus::Cancelled, $by);
            $convoy->duts()->update(['convoy_id' => null, 'updated_at' => now()]);
            ConvoyStatusChanged::dispatch($convoy, ConvoyStatus::Planned);

            return $convoy;
        });
    }
}

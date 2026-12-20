<?php

namespace App\Actions\Convoy;

use App\Actions\Convoy\Concerns\LocksConvoy;
use App\Actions\Convoy\Concerns\MovesDuts;
use App\Actions\Dut\MarkDutInTransit;
use App\Enums\ConvoyStatus;
use App\Enums\DutStatus;
use App\Events\ConvoyStatusChanged;
use App\Models\Convoy;
use App\Models\DutDocument;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** planned → en_route : départ du convoi, et de ses DUT encore au statut `issued`. */
class DepartConvoy
{
    use LocksConvoy, MovesDuts;

    public function __construct(private MarkDutInTransit $departDut) {}

    /**
     * @param  User|null  $by  chargeur ; null : le système (premier point GPS), sans contrôle de droit
     * @param  CarbonInterface|null  $at  date du premier point ; maintenant par défaut
     */
    public function handle(Convoy $convoy, ?User $by, ?CarbonInterface $at = null): Convoy
    {
        return DB::transaction(function () use ($convoy, $by, $at) {
            $by ? $this->lockAs($by, 'track', $convoy) : $this->lock($convoy);
            $convoy->transitionTo(ConvoyStatus::EnRoute, $by, attributes: ['departed_at' => $at ?? now()]);
            $this->moveDuts($convoy, DutStatus::Issued, fn (DutDocument $dut) => $this->departDut->handle($dut, $by));
            ConvoyStatusChanged::dispatch($convoy, ConvoyStatus::Planned);

            return $convoy;
        });
    }
}

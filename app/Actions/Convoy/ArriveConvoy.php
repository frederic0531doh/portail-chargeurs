<?php

namespace App\Actions\Convoy;

use App\Actions\Convoy\Concerns\LocksConvoy;
use App\Actions\Convoy\Concerns\MovesDuts;
use App\Actions\Dut\MarkDutDelivered;
use App\Enums\ConvoyEventType;
use App\Enums\ConvoyStatus;
use App\Enums\DutStatus;
use App\Events\ConvoyStatusChanged;
use App\Models\Convoy;
use App\Models\DutDocument;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** en_route / stopped → arrived : arrivée du convoi, et de ses DUT en route. */
class ArriveConvoy
{
    use LocksConvoy, MovesDuts;

    public function __construct(private MarkDutDelivered $deliverDut, private RecordConvoyEvent $record) {}

    /**
     * @param  User|null  $by  chargeur ; null : le système (véhicules suivis dans la zone de destination)
     * @param  CarbonInterface|null  $at  date d'entrée du dernier véhicule dans la zone ; maintenant par défaut
     */
    public function handle(Convoy $convoy, ?User $by, ?CarbonInterface $at = null): Convoy
    {
        return DB::transaction(function () use ($convoy, $by, $at) {
            $by ? $this->lockAs($by, 'track', $convoy) : $this->lock($convoy);
            $from = $convoy->status;
            $at ??= now();
            $convoy->transitionTo(ConvoyStatus::Arrived, $by, attributes: ['arrived_at' => $at]);
            $convoy->convoyVehicles()->update(['resting_since' => null, 'long_stop_at' => null]);
            $this->record->handle($convoy, ConvoyEventType::Arrived, $at, $convoy->destinationCheckpoint()->first(), ['by' => $by ? 'shipper' : 'system']);
            $this->moveDuts($convoy, DutStatus::InTransit, fn (DutDocument $dut) => $this->deliverDut->handle($dut, $by));
            ConvoyStatusChanged::dispatch($convoy, $from);

            return $convoy;
        });
    }
}

<?php

namespace App\Actions\Convoy\Concerns;

use App\Enums\DutStatus;
use App\Exceptions\InvalidTransition;
use App\Models\Convoy;
use App\Models\DutDocument;

/** Les DUT suivent le convoi. Un DUT déjà parti, arrivé ou annulé entre-temps est laissé tel quel. */
trait MovesDuts
{
    /** @param  callable(DutDocument): mixed  $move */
    private function moveDuts(Convoy $convoy, DutStatus $from, callable $move): void
    {
        foreach ($convoy->duts()->where('status', $from)->get() as $dut) {
            try {
                $move($dut);
            } catch (InvalidTransition) {
                // Changé par le chargeur pendant la lecture : « le premier l'emporte ».
            }
        }
    }
}

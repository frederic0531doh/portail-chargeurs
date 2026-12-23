<?php

namespace App\Actions\ShipperCard;

use App\Actions\ShipperCard\Concerns\LocksShipperCard;
use App\Enums\ShipperCardStatus;
use App\Events\ShipperCardChanged;
use App\Exceptions\InvalidTransition;
use App\Models\ShipperCard;
use App\Models\User;
use App\Support\ShipperCard\CardValidity;
use Illuminate\Support\Facades\DB;

/** suspended → active, expiring ou expired selon l'échéance (agent). Le motif de suspension est effacé. */
class ReactivateShipperCard
{
    use LocksShipperCard;

    public function handle(ShipperCard $card, User $agent): ShipperCard
    {
        return DB::transaction(function () use ($card, $agent) {
            $this->lockAs($agent, 'reactivate', $card);
            $to = CardValidity::statusFor($card);

            if ($card->status !== ShipperCardStatus::Suspended) {
                throw new InvalidTransition($card, $card->status, $to);
            }

            $card->transitionTo($to, $agent, attributes: ['suspension_reason' => null]);
            $card->logActivity('shipper_card.reactivated', ['to' => $to->value], $agent);
            ShipperCardChanged::dispatch($card, ShipperCardChanged::REACTIVATED);

            return $card;
        });
    }
}

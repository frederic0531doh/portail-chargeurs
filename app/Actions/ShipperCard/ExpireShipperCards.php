<?php

namespace App\Actions\ShipperCard;

use App\Enums\ShipperCardStatus;
use App\Events\ShipperCardChanged;
use App\Models\ShipperCard;
use App\Support\ShipperCard\CardValidity;
use Illuminate\Support\Facades\DB;

/**
 * Tâche planifiée (système) : active → expiring à 60 jours de l'échéance, puis expiring → expired après le jour de
 * l'échéance (une carte active passe par expiring). Une carte suspendue garde son statut jusqu'à sa réactivation.
 */
class ExpireShipperCards
{
    /** @return array{expiring: int, expired: int} */
    public function handle(): array
    {
        $count = ['expiring' => 0, 'expired' => 0];
        $limit = now(config('portail.timezone'))->startOfDay()->addDays((int) config('portail.shipper_cards.expiring_days') + 1)->utc();

        ShipperCard::query()->whereIn('status', [ShipperCardStatus::Active, ShipperCardStatus::Expiring])
            ->whereNotNull('expires_at')->where('expires_at', '<', $limit)
            ->lazyById()->each(function (ShipperCard $card) use (&$count) {
                DB::transaction(function () use ($card, &$count) {
                    $card = ShipperCard::query()->lockForUpdate()->find($card->getKey());

                    if ($card === null || ! $card->status->isCurrent()) {
                        return;
                    }

                    $to = CardValidity::statusFor($card);

                    if ($to === ShipperCardStatus::Active) {
                        return;
                    }

                    if ($card->status === ShipperCardStatus::Active) {
                        $card->transitionTo(ShipperCardStatus::Expiring);
                        $count['expiring']++;
                    }

                    if ($to === ShipperCardStatus::Expired) {
                        $card->transitionTo(ShipperCardStatus::Expired);
                        ShipperCardChanged::dispatch($card, ShipperCardChanged::EXPIRED);
                        $count['expired']++;
                    }
                });
            });

        return $count;
    }
}

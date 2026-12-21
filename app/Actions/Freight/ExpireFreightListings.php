<?php

namespace App\Actions\Freight;

use App\Enums\FreightCapacityStatus;
use App\Enums\FreightOfferStatus;
use App\Models\FreightCapacity;
use App\Models\FreightOffer;

/** Tâche planifiée (`portail:expire-freight`) : offres dont la clôture est passée, camions dont la disponibilité est passée. */
class ExpireFreightListings
{
    public function __construct(private ExpireFreightOffer $expireOffer, private ExpireFreightCapacity $expireCapacity) {}

    /** @return array{offers: int, capacities: int} nombre d'annonces expirées */
    public function handle(): array
    {
        $count = ['offers' => 0, 'capacities' => 0];

        FreightOffer::query()->where('status', FreightOfferStatus::Open)->where('closing_at', '<=', now())
            ->chunkById(100, function ($offers) use (&$count) {
                foreach ($offers as $offer) {
                    $count['offers'] += (int) ($this->expireOffer->handle($offer)->status === FreightOfferStatus::Expired);
                }
            });

        FreightCapacity::query()->where('status', FreightCapacityStatus::Open)->past()
            ->chunkById(100, function ($capacities) use (&$count) {
                foreach ($capacities as $capacity) {
                    $count['capacities'] += (int) ($this->expireCapacity->handle($capacity)->status === FreightCapacityStatus::Expired);
                }
            });

        return $count;
    }
}

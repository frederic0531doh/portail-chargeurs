<?php

namespace App\Support\Admin;

use App\Enums\FreightCapacityStatus;
use App\Enums\FreightOfferStatus;
use App\Enums\TruckType;
use App\Models\FreightCapacity;
use App\Models\FreightOffer;
use App\Models\FreightProposal;
use Illuminate\Database\Eloquent\Builder;

/**
 * Chiffres de la Bourse de Fret sur une période de publication. Taux d'attribution : part des offres attribuées (ou
 * attribuées puis clôturées) parmi celles dont l'issue est connue ; les offres encore ouvertes n'y entrent pas.
 */
final class FreightStatistics
{
    /** Offres attribuées : attribuées, ou clôturées une fois le transport fait. */
    public const AWARDED = [FreightOfferStatus::Awarded, FreightOfferStatus::Closed];

    /**
     * @return array{
     *     offers: int, open: int, awarded: int, expired: int, cancelled: int, moderated: int,
     *     decided: int, rate: ?float, proposals: int, per_offer: ?float,
     *     capacities: int, trucks: int, capacities_moderated: int, marketplace: int, available: int,
     *     by_truck: list<array{type: TruckType, offers: int, awarded: int, decided: int, rate: ?float}>
     * }
     */
    public static function between(string $from, string $to): array
    {
        $offers = fn (): Builder => FreightRegister::publishedBetween(FreightRegister::offers(), $from, $to);

        $byStatus = $offers()->toBase()
            ->selectRaw('status, truck_type, case when cancellation_reason is null then 0 else 1 end as moderated, count(*) as total')
            ->groupBy('status', 'truck_type', 'moderated')->get();

        $count = fn (callable $filter) => (int) $byStatus->filter($filter)->sum('total');
        $is = fn (FreightOfferStatus ...$statuses) => fn ($row) => in_array($row->status, array_column($statuses, 'value'), true);
        $cancelled = $is(FreightOfferStatus::Cancelled);

        $total = $count(fn () => true);
        $awarded = $count($is(...self::AWARDED));
        $decided = $total - $count($is(FreightOfferStatus::Open));

        $proposals = FreightProposal::query()->whereIn('freight_offer_id', $offers()->select('freight_offers.id'))->count();
        $capacities = FreightRegister::capacitiesPublishedBetween(FreightCapacity::query(), $from, $to);

        return [
            'offers' => $total,
            'open' => $count($is(FreightOfferStatus::Open)),
            'awarded' => $awarded,
            'expired' => $count($is(FreightOfferStatus::Expired)),
            'cancelled' => $count(fn ($row) => $cancelled($row) && ! $row->moderated),
            'moderated' => $count(fn ($row) => $cancelled($row) && $row->moderated),
            'decided' => $decided,
            'rate' => self::rate($awarded, $decided),
            'proposals' => $proposals,
            'per_offer' => $total === 0 ? null : round($proposals / $total, 1),
            'capacities' => (clone $capacities)->count(),
            'trucks' => (int) (clone $capacities)->sum('trucks_count'),
            'capacities_moderated' => (clone $capacities)->where('status', FreightCapacityStatus::Cancelled)->whereNotNull('cancellation_reason')->count(),
            'marketplace' => FreightOffer::query()->marketplace()->count(),
            'available' => FreightCapacity::query()->available()->count(),
            'by_truck' => collect(TruckType::cases())->map(function (TruckType $type) use ($count, $is) {
                $ofType = fn (callable $filter) => $count(fn ($row) => $row->truck_type === $type->value && $filter($row));
                $awarded = $ofType($is(...self::AWARDED));
                $decided = $ofType(fn ($row) => $row->status !== FreightOfferStatus::Open->value);

                return ['type' => $type, 'offers' => $ofType(fn () => true), 'awarded' => $awarded, 'decided' => $decided, 'rate' => self::rate($awarded, $decided)];
            })->all(),
        ];
    }

    /** Pourcentage arrondi à l'unité, ou null sans offre dont l'issue est connue. */
    private static function rate(int $awarded, int $decided): ?float
    {
        return $decided === 0 ? null : round($awarded * 100 / $decided);
    }
}

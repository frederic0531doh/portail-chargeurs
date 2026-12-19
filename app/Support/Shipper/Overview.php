<?php

namespace App\Support\Shipper;

use App\Enums\DutStatus;
use App\Models\Convoy;
use App\Models\ConvoyVehicle;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\ShipperCard;
use App\Models\Vehicle;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Chiffres et convois du tableau de bord de la structure active, communs au web et à l'API. Lecture seule. */
class Overview
{
    private const CONVOYS = 3;

    public function __construct(private Organization $organization) {}

    /** @return Collection<int, Convoy> convois en route, les derniers partis d'abord, avec `vehicles_count` */
    public function convoys(): Collection
    {
        return $this->activeConvoys()->withCount('vehicles')->latest('departed_at')->latest('id')->limit(self::CONVOYS)->get();
    }

    public function card(): ?ShipperCard
    {
        return $this->organization->shipperCards()->latest('id')->first();
    }

    /**
     * Mois civil du fuseau de l'OIC. La date d'émission est celle de l'historique des statuts ; à défaut
     * d'historique, celle de la création. À remplacer par `issued_at` avec le module DUT.
     */
    public function dutIssuedThisMonth(): int
    {
        $start = now(config('portail.timezone'))->toImmutable()->startOfMonth();
        [$from, $to] = [$start->utc(), $start->addMonth()->utc()];
        $inMonth = fn (Builder $query) => $query->where('created_at', '>=', $from)->where('created_at', '<', $to);

        return $this->organization->dutDocuments()
            ->whereIn('status', [DutStatus::Issued, DutStatus::InTransit, DutStatus::Delivered])
            ->where(fn (Builder $query) => $query
                ->whereHas('statusHistories', fn (Builder $history) => $inMonth($history->where('to', DutStatus::Issued)))
                ->orWhere(fn (Builder $query) => $inMonth($query)
                    ->whereDoesntHave('statusHistories', fn (Builder $history) => $history->where('to', DutStatus::Issued))))
            ->count();
    }

    public function dutInTransit(): int
    {
        return $this->organization->dutDocuments()->where('status', DutStatus::InTransit)->count();
    }

    public function trucksFollowed(): int
    {
        return Vehicle::query()->whereIn('id', ConvoyVehicle::query()->select('vehicle_id')
            ->whereIn('convoy_id', $this->activeConvoys()->select('id')))->count();
    }

    /** 0 est la valeur par défaut de la colonne : la progression n'est pas encore connue. */
    public static function progress(Convoy $convoy): ?int
    {
        return $convoy->progress > 0 ? min(100, $convoy->progress) : null;
    }

    /** « En direct » : position moins ancienne que le seuil d'arrêt prolongé, seule durée de suivi des paramètres. */
    public static function isRecent(?CarbonInterface $position): bool
    {
        return $position !== null && $position->gte(now()->subMinutes((int) Setting::get('long_stop_minutes')));
    }

    private function activeConvoys(): Builder
    {
        return $this->organization->convoys()->whereIn('status', Counters::CONVOY_ACTIVE);
    }
}

<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\BscStatus;
use App\Enums\DutStatus;
use App\Enums\FieldRequestStatus;
use App\Models\Convoy;
use App\Models\ConvoyVehicle;
use App\Models\ObservatoryPublication;
use App\Models\Organization;
use App\Models\SeminarSession;
use App\Models\Setting;
use App\Models\ShipperCard;
use App\Models\Vehicle;
use App\Support\DisplayDate;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Chiffres et textes du tableau de bord de la structure active. Lecture seule. */
class ShipperDashboard
{
    private const CONVOYS = 3;

    public function __construct(private Organization $organization, private ShipperCounters $counters) {}

    /** @return list<array{label: string, value: int, note: string, url: string}> */
    public function kpis(): array
    {
        return [
            ['label' => __('portail.dashboard.kpi.bsc'), 'value' => $this->counters->bscPending(), 'note' => $this->bscNote(), 'url' => route('app.bsc.index')],
            ['label' => __('portail.dashboard.kpi.dut'), 'value' => $this->dutIssuedThisMonth(), 'note' => trans_choice('portail.dashboard.kpi.trips', $this->dutInTransit()), 'url' => route('app.dut.index')],
            ['label' => __('portail.dashboard.kpi.convoys'), 'value' => $this->counters->convoysActive(), 'note' => trans_choice('portail.dashboard.kpi.trucks', $this->trucksFollowed()), 'url' => route('app.convoys.index')],
            ['label' => __('portail.dashboard.kpi.field'), 'value' => $this->counters->fieldPending()->sum('total'), 'note' => $this->fieldNote(), 'url' => route('app.field.index')],
        ];
    }

    /** @return Collection<int, array{reference: string, trucks: ?string, tag: string, notes: list<string>, progress: ?int}> */
    public function convoys(): Collection
    {
        return $this->activeConvoys()->withCount('vehicles')->latest('departed_at')->latest('id')->limit(self::CONVOYS)->get()
            ->map(fn (Convoy $convoy) => [
                'reference' => $convoy->reference,
                'trucks' => $convoy->vehicles_count ? trans_choice('portail.dashboard.trucks', $convoy->vehicles_count) : null,
                'tag' => match (true) {
                    $convoy->escorted => __('portail.dashboard.escorted'),
                    $convoy->last_position_at !== null => __('portail.dashboard.located'),
                    default => $convoy->status->label(),
                },
                'notes' => array_values(array_filter([
                    $convoy->origin.' → '.$convoy->destination,
                    $convoy->eta ? __('portail.dashboard.eta', ['time' => $this->moment($convoy->eta)]) : null,
                    $convoy->last_position_at && ! $this->isRecent($convoy->last_position_at)
                        ? __('portail.dashboard.last_position', ['time' => $this->moment($convoy->last_position_at)]) : null,
                ])),
                // 0 est la valeur par défaut de la colonne : la progression n'est pas encore connue.
                'progress' => $convoy->progress > 0 ? min(100, $convoy->progress) : null,
            ]);
    }

    public function isLive(): bool
    {
        return $this->isRecent($this->counters->lastPositionAt());
    }

    public function card(): ?ShipperCard
    {
        return $this->organization->shipperCards()->latest('id')->first();
    }

    /** Prochaine session publiée ; une session publiée sans date passe après celles qui en ont une. */
    public function nextSeminar(): ?SeminarSession
    {
        return SeminarSession::query()->where('is_published', true)
            ->where(fn (Builder $query) => $query->where('starts_at', '>=', now())->orWhereNull('starts_at'))
            ->orderByRaw('case when starts_at is null then 1 else 0 end')->orderBy('starts_at')->orderBy('id')->first();
    }

    public function lastPublication(): ?ObservatoryPublication
    {
        return ObservatoryPublication::query()->where('is_public', true)->where('published_at', '<=', now())
            ->latest('published_at')->latest('id')->first();
    }

    private function bscNote(): string
    {
        $bsc = $this->counters->bsc();

        foreach ([BscStatus::Incomplete, BscStatus::AwaitingPayment, BscStatus::Draft] as $status) {
            if ($count = (int) $bsc->get($status->value)) {
                return trans_choice('portail.dashboard.kpi.bsc_'.$status->value, $count);
            }
        }

        return __('portail.dashboard.kpi.'.($this->counters->bscPending() ? 'bsc_nothing_due' : 'none'));
    }

    private function fieldNote(): string
    {
        $pending = $this->counters->fieldPending();

        if ($pending->sum('total') === 1) {
            return $pending[0]['type']->label().' '.Str::lcfirst($pending[0]['status']->label());
        }

        $toConfirm = $pending->where('status', FieldRequestStatus::Submitted)->sum('total');

        return match (true) {
            $pending->isEmpty() => __('portail.dashboard.kpi.none'),
            $toConfirm > 0 => trans_choice('portail.dashboard.kpi.field_to_confirm', $toConfirm),
            default => __('portail.dashboard.kpi.field_in_review'),
        };
    }

    /**
     * Mois civil du fuseau de l'OIC. La date d'émission est celle de l'historique des statuts ; à défaut
     * d'historique, celle de la création. TODO portail-api : colonne `issued_at`.
     */
    private function dutIssuedThisMonth(): int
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

    private function dutInTransit(): int
    {
        return $this->organization->dutDocuments()->where('status', DutStatus::InTransit)->count();
    }

    private function trucksFollowed(): int
    {
        return Vehicle::query()->whereIn('id', ConvoyVehicle::query()->select('vehicle_id')
            ->whereIn('convoy_id', $this->activeConvoys()->select('id')))->count();
    }

    private function activeConvoys(): Builder
    {
        return $this->organization->convoys()->whereIn('status', ShipperCounters::CONVOY_ACTIVE);
    }

    /** Récente : moins ancienne que le seuil d'arrêt prolongé, seule durée de suivi définie dans les paramètres. */
    private function isRecent(?CarbonInterface $position): bool
    {
        return $position !== null && $position->gte(now()->subMinutes((int) Setting::get('long_stop_minutes')));
    }

    /** « 17 h 40 » aujourd'hui, « demain 9 h », sinon « 21 déc. 9 h ». */
    private function moment(CarbonInterface $date): string
    {
        $local = $date->toImmutable()->setTimezone(config('portail.timezone'));
        $today = now(config('portail.timezone'))->toImmutable();
        $time = DisplayDate::format($date, match (true) {
            ! app()->isLocale('fr') => 'h:mm A',
            $local->minute === 0 => "H[\u{00A0}h]",
            default => "H[\u{00A0}h\u{00A0}]mm",
        });

        return match (true) {
            $local->isSameDay($today) => $time,
            $local->isSameDay($today->addDay()) => __('portail.dashboard.tomorrow', ['time' => $time]),
            default => DisplayDate::format($date, app()->isLocale('fr') ? 'D MMM' : 'MMM D').' '.$time,
        };
    }
}

<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\BscStatus;
use App\Enums\FieldRequestStatus;
use App\Models\Convoy;
use App\Models\ObservatoryPublication;
use App\Models\Organization;
use App\Models\SeminarSession;
use App\Models\ShipperCard;
use App\Models\User;
use App\Support\DisplayDate;
use App\Support\Shipper\Overview;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Textes du tableau de bord web ; les chiffres viennent du domaine (App\Support\Shipper\Overview). Lecture seule. */
class ShipperDashboard
{
    private Overview $overview;

    public function __construct(Organization $organization, private ShipperCounters $counters)
    {
        $this->overview = new Overview($organization);
    }

    /** @return list<array{label: string, value: int, note: string, url: string}> */
    public function kpis(): array
    {
        return [
            ['label' => __('portail.dashboard.kpi.bsc'), 'value' => $this->counters->bscPending(), 'note' => $this->bscNote(), 'url' => route('app.bsc.index')],
            ['label' => __('portail.dashboard.kpi.dut'), 'value' => $this->overview->dutIssuedThisMonth(), 'note' => trans_choice('portail.dashboard.kpi.trips', $this->overview->dutInTransit()), 'url' => route('app.dut.index')],
            ['label' => __('portail.dashboard.kpi.convoys'), 'value' => $this->counters->convoysActive(), 'note' => trans_choice('portail.dashboard.kpi.trucks', $this->overview->trucksFollowed()), 'url' => route('app.convoys.index')],
            ['label' => __('portail.dashboard.kpi.field'), 'value' => $this->counters->fieldPending()->sum('total'), 'note' => $this->fieldNote(), 'url' => route('app.field.index')],
        ];
    }

    /** @return Collection<int, array{reference: string, trucks: ?string, tag: string, notes: list<string>, progress: ?int}> */
    public function convoys(): Collection
    {
        return $this->overview->convoys()->toBase()->map(fn (Convoy $convoy) => [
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
                $convoy->last_position_at && ! Overview::isRecent($convoy->last_position_at)
                    ? __('portail.dashboard.last_position', ['time' => $this->moment($convoy->last_position_at)]) : null,
            ])),
            'progress' => Overview::progress($convoy),
        ]);
    }

    public function isLive(): bool
    {
        return Overview::isRecent($this->counters->lastPositionAt());
    }

    public function card(): ?ShipperCard
    {
        return $this->overview->card();
    }

    /** Prochaine session publiée et non annulée ; une session sans date passe après celles qui en ont une. */
    public function nextSeminar(): ?SeminarSession
    {
        return SeminarSession::query()->where('is_published', true)->whereNull('cancelled_at')
            ->where(fn (Builder $query) => $query->where('starts_at', '>=', now())->orWhereNull('starts_at'))
            ->orderByRaw('case when starts_at is null then 1 else 0 end')->orderBy('starts_at')->orderBy('id')->first();
    }

    /** Dernière publication de l'Observatoire lisible par cet utilisateur (publiée, parue, publique ou réservée). */
    public function lastPublication(User $user): ?ObservatoryPublication
    {
        return ObservatoryPublication::query()->visibleTo($user)->latest('published_at')->latest('id')->first();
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

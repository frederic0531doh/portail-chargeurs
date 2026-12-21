@extends('layouts.admin', ['title' => 'Statistiques de la Bourse de Fret', 'breadcrumbs' => [['label' => 'Bourse de Fret', 'url' => route('admin.freight.index')], ['label' => 'Statistiques']]])

@php
    use App\Support\Admin\FreightRegister;
    use App\Support\DisplayDate;

    $number = fn (int $value) => number_format($value, 0, ',', "\u{202F}");
    $percent = fn (?float $rate) => $rate === null ? '—' : $number((int) $rate)."\u{202F}%";
    $period = match (true) {
        $from !== '' && $to !== '' => 'Offres publiées du '.DisplayDate::format(FreightRegister::day($from), 'DD/MM/YYYY').' au '.DisplayDate::format(FreightRegister::day($to), 'DD/MM/YYYY'),
        $from !== '' => 'Offres publiées depuis le '.DisplayDate::format(FreightRegister::day($from), 'DD/MM/YYYY'),
        $to !== '' => 'Offres publiées jusqu’au '.DisplayDate::format(FreightRegister::day($to), 'DD/MM/YYYY'),
        default => 'Toutes les offres publiées',
    };
@endphp

@section('content')
    <x-admin.page-header eyebrow="Bourse de Fret" title="Statistiques" :subtitle="$period" />

    @include('admin.freight.partials.nav')

    <form method="get" class="flex flex-wrap items-end gap-3 rounded-box border border-base-300 bg-base-100 p-4">
        <x-admin.form-field name="du" type="date" label="Publiées du" :value="$from" />
        <x-admin.form-field name="au" type="date" label="au" :value="$to" />
        <button class="btn btn-neutral btn-outline">Afficher</button>
        @if ($from !== '' || $to !== '')
            <a class="btn btn-ghost" href="{{ route('admin.freight.statistics') }}">Toute la période</a>
        @endif
    </form>

    <section aria-labelledby="stats-offres" class="flex flex-col gap-3">
        <h2 id="stats-offres" class="text-lg font-semibold">Offres</h2>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-admin.stat label="Offres publiées" :value="$stats['offers']" icon="swap" />
            <x-admin.stat label="Taux d’attribution" :value="$percent($stats['rate'])" :hint="$stats['decided'] === 0 ? 'aucune offre terminée' : $number($stats['awarded']).' attribuée(s) sur '.$number($stats['decided']).' terminée(s)'" icon="check" />
            <x-admin.stat label="Propositions reçues" :value="$stats['proposals']" :hint="$stats['per_offer'] === null ? null : number_format($stats['per_offer'], 1, ',', '').' par offre en moyenne'" icon="chat" />
            <x-admin.stat label="Sur la place de marché" :value="$stats['marketplace']" hint="offres ouvertes en ce moment, toutes périodes" icon="clock" />
        </div>

        <div class="overflow-x-auto rounded-box border border-base-300 bg-base-100">
            <table class="table">
                <caption class="sr-only">Offres par issue</caption>
                <thead><tr><th scope="col">Issue</th><th scope="col" class="text-right">Offres</th></tr></thead>
                <tbody>
                    @foreach ([
                        'Encore ouvertes' => $stats['open'],
                        'Attribuées (y compris clôturées)' => $stats['awarded'],
                        'Expirées sans attribution' => $stats['expired'],
                        'Annulées par la structure' => $stats['cancelled'],
                        'Retirées par l’OIC' => $stats['moderated'],
                    ] as $label => $value)
                        <tr><th scope="row" class="font-normal">{{ $label }}</th><td class="text-right tabular-nums">{{ $number($value) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="text-sm text-base-content/70">Le taux d’attribution rapporte les offres attribuées aux offres terminées (attribuées, expirées, annulées ou retirées) ; les offres encore ouvertes n’y entrent pas.</p>
    </section>

    <section aria-labelledby="stats-camions" class="flex flex-col gap-3">
        <h2 id="stats-camions" class="text-lg font-semibold">Par type de camion</h2>
        <div class="overflow-x-auto rounded-box border border-base-300 bg-base-100">
            <table class="table table-zebra">
                <caption class="sr-only">Offres et taux d’attribution par type de camion</caption>
                <thead><tr><th scope="col">Type de camion</th><th scope="col" class="text-right">Offres publiées</th><th scope="col" class="text-right">Attribuées</th><th scope="col" class="text-right">Taux d’attribution</th></tr></thead>
                <tbody>
                    @foreach ($stats['by_truck'] as $row)
                        <tr>
                            <th scope="row" class="font-normal">{{ $row['type']->label() }}</th>
                            <td class="text-right tabular-nums">{{ $number($row['offers']) }}</td>
                            <td class="text-right tabular-nums">{{ $number($row['awarded']) }}</td>
                            <td class="text-right tabular-nums">{{ $percent($row['rate']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section aria-labelledby="stats-transporteurs" class="flex flex-col gap-3">
        <h2 id="stats-transporteurs" class="text-lg font-semibold">Camions disponibles</h2>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-admin.stat label="Publications de camions" :value="$stats['capacities']" hint="publiées sur la période" icon="truck" />
            <x-admin.stat label="Camions proposés" :value="$stats['trucks']" hint="total des publications de la période" icon="truck" />
            <x-admin.stat label="Retirées par l’OIC" :value="$stats['capacities_moderated']" hint="publications de la période" icon="alert" />
            <x-admin.stat label="Disponibles en ce moment" :value="$stats['available']" hint="publications sur la place de marché" icon="clock" />
        </div>
    </section>
@endsection

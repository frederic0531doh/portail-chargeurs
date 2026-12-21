@extends('layouts.admin', ['title' => 'Tableau de bord'])

@section('content')
    <x-admin.page-header eyebrow="Administration" title="Tableau de bord" :subtitle="'Situation au '.\App\Support\DisplayDate::format(now(), 'DD/MM/YYYY HH:mm')" />

    @if ($stats)
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($stats as $stat)
                <x-admin.stat :label="$stat['label']" :value="$stat['value']" :hint="$stat['hint']" :icon="$stat['icon']" :url="$stat['url']" />
            @endforeach
        </div>
    @else
        <x-admin.panel><x-admin.empty-state title="Aucun compteur pour votre rôle." text="Vos modules apparaissent dans le menu." /></x-admin.panel>
    @endif

    <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-2">
        <x-admin.panel :title="'Mes dossiers assignés'.($assignedCount ? ' ('.$assignedCount.')' : '')">
            @if ($assigned->isEmpty())
                <x-admin.empty-state title="Aucun dossier ne vous est assigné." />
            @else
                <div class="overflow-x-auto">
                    <table class="table table-sm">
                        <thead><tr><th scope="col">Référence</th><th scope="col">Structure</th><th scope="col">Statut</th><th scope="col">Ancienneté</th></tr></thead>
                        <tbody>
                            @foreach ($assigned as $record)
                                <tr>
                                    <th scope="row" class="whitespace-nowrap"><x-admin.record-link :record="$record" /></th>
                                    <td>{{ $record->organization?->legal_name ?? 'Invité' }}</td>
                                    <td><x-admin.status-badge :status="$record->currentStatus()" /></td>
                                    <td><x-admin.age-badge :since="$record->sent_at ?? $record->created_at" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($assignedCount > $assigned->count())
                    <p class="text-sm text-base-content/70">Les {{ $assigned->count() }} plus anciens sont affichés.</p>
                @endif
                @can('admin.bsc')
                    <a class="link link-primary self-start" href="{{ route('admin.bsc.index', ['agent' => \App\Support\Admin\BscQueue::MINE]) }}">Voir tous mes BSC</a>
                @endcan
            @endif
        </x-admin.panel>

        @if ($services)
            @php($max = max(1, ...array_column($services, 'value')))
            <x-admin.panel title="Demandes par service">
                <p class="text-sm text-base-content/70">Créées depuis 30 jours, hors brouillons.</p>
                <dl class="flex flex-col gap-3">
                    @foreach ($services as $service)
                        <div class="grid grid-cols-[minmax(0,9rem)_1fr_3rem] items-center gap-3">
                            <dt class="text-sm">{{ $service['label'] }}</dt>
                            <dd class="contents">
                                <progress class="progress progress-primary w-full" value="{{ $service['value'] }}" max="{{ $max }}" aria-hidden="true"></progress>
                                <span class="text-right font-semibold tabular-nums">{{ number_format($service['value'], 0, ',', "\u{202F}") }}</span>
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </x-admin.panel>
        @endif

        @if ($alerts !== null)
            <x-admin.panel title="Alertes convois à acquitter">
                @if ($alerts->isEmpty())
                    <x-admin.empty-state title="Aucune alerte à acquitter." icon="map-pin" />
                @else
                    <ul class="divide-y divide-base-300">
                        @foreach ($alerts as $alert)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                                <span><strong><x-admin.record-link :record="$alert->convoy" /></strong> — {{ $alert->type->label() }}</span>
                                <span class="text-sm text-base-content/70">{{ \App\Support\DisplayDate::format($alert->occurred_at, 'DD/MM/YYYY HH:mm') ?? 'Date inconnue' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <a class="link link-primary self-start" href="{{ route('admin.convoys.alerts.index') }}">Voir la file des alertes</a>
            </x-admin.panel>
        @endif
    </div>
@endsection

@extends('layouts.admin', ['title' => $convoy->reference, 'breadcrumbs' => [['label' => 'Convois et géolocalisation', 'url' => route('admin.convoys.index')], ['label' => $convoy->reference]]])

@php
    use App\Enums\ActivityChannel;
    use App\Support\Admin\ConvoyActivity;
    use App\Support\DisplayDate;

    $date = fn ($at) => DisplayDate::format($at, 'DD/MM/YYYY HH:mm');
    $destination = $convoy->destinationCheckpoint;
    $details = [
        'Origine' => $convoy->origin ?? 'Non renseignée',
        'Destination' => $convoy->destination ?? 'Non renseignée',
        'Zone de destination' => $destination ? $destination->name.' ('.$destination->kind->label().')' : 'Aucune : l’arrivée est déclarée par le chargeur',
        'Arrivée prévue' => $date($convoy->eta) ?? 'Non renseignée',
        'Créé le' => $date($convoy->created_at),
        'Parti le' => $date($convoy->departed_at) ?? '—',
        'Arrivé le' => $date($convoy->arrived_at) ?? '—',
        'Dernière position reçue' => $date($convoy->last_position_at) ?? 'Aucune',
        'Escorte' => $convoy->escorted ? 'Oui' : 'Non',
        'Progression' => $convoy->knownProgress() !== null ? $convoy->knownProgress().' %' : 'Inconnue (aucun tracé de référence)',
    ];
@endphp

@section('content')
    @include('admin.convoys.partials.nav')

    <x-admin.record-layout eyebrow="Convoi" :title="$convoy->reference" :status="$convoy->status"
        :back="route('admin.convoys.index')" back-label="Retour aux convois" aside-label="Alertes du convoi">

        @if ($pendingAlerts->isNotEmpty())
            <div class="alert alert-warning" role="note">
                <x-admin.icon name="alert" class="size-5" />
                <span class="font-medium">{{ $pendingAlerts->count() === 1 ? '1 alerte à traiter' : $pendingAlerts->count().' alertes à traiter' }} sur ce convoi.</span>
                <a class="link font-semibold lg:hidden" href="#alertes-a-traiter">Aller aux alertes</a>
            </div>
        @endif

        <x-admin.panel title="Convoi">
            <dl class="grid gap-3 sm:grid-cols-2">
                <div class="min-w-0 break-words">
                    <dt class="text-sm text-base-content/70">Structure</dt>
                    <dd>
                        @can('admin.organizations')
                            <a class="link link-primary" href="{{ route('admin.organizations.show', $convoy->organization) }}">{{ $convoy->organization->legal_name }}</a>
                        @else
                            {{ $convoy->organization->legal_name }}
                        @endcan
                    </dd>
                </div>
                @foreach ($details as $label => $value)
                    <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
        </x-admin.panel>

        <x-admin.panel title="Véhicules et dernières positions">
            <div class="overflow-x-auto">
                <table class="table table-zebra">
                    <caption class="sr-only">Véhicules du convoi {{ $convoy->reference }}</caption>
                    <thead>
                        <tr><th scope="col">Immatriculation</th><th scope="col">Boîtier GPS</th><th scope="col">DUT</th><th scope="col">Dernière position</th><th scope="col">Situation</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($convoy->convoyVehicles as $line)
                            @php($position = $positions[$line->vehicle_id] ?? null)
                            <tr>
                                <th scope="row" class="whitespace-nowrap">
                                    {{ $line->vehicle?->plate ?? 'Véhicule retiré' }}
                                    @if ($line->vehicle?->type)<span class="block text-sm font-normal text-base-content/70">{{ $line->vehicle->type->label() }}</span>@endif
                                </th>
                                <td class="whitespace-nowrap">{{ $line->vehicle?->tracker_id ?? 'Aucun' }}</td>
                                <td class="whitespace-nowrap">
                                    @if ($line->dutDocument)
                                        <x-admin.record-link :record="$line->dutDocument" />
                                        <x-admin.status-badge :status="$line->dutDocument->status" class="badge-sm" />
                                    @else
                                        Aucun
                                    @endif
                                </td>
                                <td>
                                    @if ($position)
                                        @include('admin.convoys.partials.position', ['lat' => $position->lat, 'lng' => $position->lng, 'at' => $position->recorded_at])
                                        @if ($position->speed_kmh !== null)<span class="block text-sm tabular-nums">{{ number_format((float) $position->speed_kmh, 0, ',', "\u{202F}") }} km/h</span>@endif
                                    @else
                                        <span class="text-base-content/70">Aucune</span>
                                    @endif
                                </td>
                                <td class="min-w-40">
                                    @if ($line->arrived_at)
                                        Entré dans la zone de destination le {{ $date($line->arrived_at) }}
                                    @elseif ($line->long_stop_at)
                                        <span class="font-semibold">Arrêt prolongé</span> depuis le {{ $date($line->resting_since) }}
                                    @elseif ($line->resting_since)
                                        À l’arrêt depuis le {{ $date($line->resting_since) }}
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="text-sm text-base-content/70">Positions reçues pendant la vie du convoi, de sa création à son arrivée. Un véhicule sans boîtier n’envoie aucun point.</p>
        </x-admin.panel>

        <x-admin.panel title="Événements du suivi">
            @if ($convoy->events->isEmpty())
                <p class="text-base-content/70">Aucun événement enregistré.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($convoy->events as $event)
                        <li class="flex flex-col gap-1 py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <strong class="flex flex-wrap items-center gap-2">
                                    {{ $event->type->label() }}
                                    @if ($event->isAlert())
                                        @if ($event->acknowledged_at)
                                            <span class="badge badge-sm badge-soft badge-success text-base-content">Acquittée</span>
                                        @else
                                            <span class="badge badge-sm badge-warning">À traiter</span>
                                        @endif
                                    @endif
                                </strong>
                                <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $event->occurred_at?->toIso8601String() }}">{{ $date($event->occurred_at) ?? 'Date inconnue' }}</time>
                            </div>
                            @include('admin.convoys.partials.event-details', ['event' => $event, 'plates' => $plates])
                            @if ($event->acknowledged_at)
                                <p class="text-sm text-base-content/70">Acquittée le {{ $date($event->acknowledged_at) }} par {{ $event->acknowledgedBy?->name ?? 'un compte supprimé' }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-admin.panel>

        <x-admin.status-timeline :record="$convoy" title="Historique des statuts" />

        <x-admin.panel title="Journal">
            @if ($journal->isEmpty())
                <p class="text-base-content/70">Aucun événement enregistré.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($journal as $log)
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <strong>{{ ConvoyActivity::from($log->action)->label() }}</strong>
                                <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $log->created_at->toIso8601String() }}">{{ $date($log->created_at) }}</time>
                            </div>
                            <p class="text-sm text-base-content/70">Par {{ $log->user?->name ?? ($log->channel === ActivityChannel::System ? 'le système' : 'un compte supprimé') }} — {{ $log->channel->label() }}</p>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-admin.panel>

        <x-slot:aside>
            <x-admin.panel title="Alertes à traiter" id="alertes-a-traiter" class="scroll-mt-20">
                @if ($pendingAlerts->isEmpty())
                    <p class="text-base-content/70">Aucune alerte à traiter.</p>
                @else
                    <ul class="flex flex-col gap-3">
                        @foreach ($pendingAlerts as $alert)
                            <li class="flex flex-col gap-2 rounded-box border border-base-300 p-3">
                                <p><strong>{{ $alert->type->label() }}</strong><span class="block text-sm text-base-content/70">{{ $date($alert->occurred_at) ?? 'Date inconnue' }} — <x-admin.age-badge :since="$alert->occurred_at" /></span></p>
                                @can('acknowledge', $alert)
                                    <form method="post" action="{{ route('admin.convoys.alerts.acknowledge', $alert) }}" data-once>
                                        @csrf
                                        <input type="hidden" name="retour" value="convoi">
                                        <button class="btn btn-primary btn-sm w-full">Acquitter<span class="sr-only"> l’alerte {{ $alert->type->label() }} du {{ $date($alert->occurred_at) }}</span></button>
                                    </form>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                @endif
                <a class="link link-primary self-start" href="{{ route('admin.convoys.alerts.index') }}">Voir la file des alertes</a>
            </x-admin.panel>

            <x-admin.panel title="Statut du convoi">
                <p class="text-base-content/70">L’OIC ne change pas le statut d’un convoi : le départ, l’arrivée et l’annulation viennent du chargeur ou du suivi GPS. Acquitter une alerte ne prévient pas le chargeur.</p>
            </x-admin.panel>
        </x-slot:aside>
    </x-admin.record-layout>
@endsection

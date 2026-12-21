@extends('layouts.admin', ['title' => 'Convois', 'breadcrumbs' => [['label' => 'Convois et géolocalisation']]])

@php
    use App\Support\DisplayDate;
@endphp

@section('content')
    <x-admin.page-header eyebrow="Plateformes" title="Convois et géolocalisation" subtitle="Suivi de tous les convois, les plus récents en tête. Départ, arrivée et annulation viennent du chargeur ou du suivi GPS." />

    @include('admin.convoys.partials.nav')

    <x-admin.queue-tabs :statuses="$statuses" :counts="$counts" :current="$status?->value" />

    <x-admin.data-table id="convois" caption="Convois" :rows="$convoys" :sort="$sort" search="Référence, structure, trajet ou immatriculation" empty="Aucun convoi ne correspond à ces critères."
        :columns="['reference' => ['label' => 'Référence', 'sortable' => true], 'organization' => 'Structure', 'route' => 'Trajet', 'vehicles' => 'Véhicules', 'status' => 'Statut', 'last_position_at' => ['label' => 'Dernière position', 'sortable' => true], 'alerts' => 'Alertes', 'created_at' => ['label' => 'Créé le', 'sortable' => true]]">
        @foreach ($convoys as $convoy)
            <tr>
                <th scope="row" class="whitespace-nowrap"><x-admin.record-link :record="$convoy" /></th>
                <td class="min-w-40 break-words">{{ $convoy->organization->legal_name }}</td>
                <td class="min-w-40 break-words"><span class="whitespace-nowrap">{{ $convoy->origin ?? '—' }} →</span> <span class="whitespace-nowrap">{{ $convoy->destination ?? '—' }}</span></td>
                <td class="tabular-nums">{{ $convoy->convoy_vehicles_count }}</td>
                <td><x-admin.status-badge :status="$convoy->status" /></td>
                <td class="whitespace-nowrap">{{ DisplayDate::format($convoy->last_position_at, 'DD/MM/YYYY HH:mm') ?? 'Aucune' }}</td>
                <td>
                    @if ($convoy->pending_alerts_count)
                        <a class="badge badge-warning font-semibold tabular-nums" href="{{ route('admin.convoys.alerts.index', ['convoi' => $convoy->uuid]) }}">{{ $convoy->pending_alerts_count }}<span class="sr-only"> alerte(s) à traiter pour {{ $convoy->reference }}</span></a>
                    @else
                        <span class="text-base-content/60">—</span>
                    @endif
                </td>
                <td class="whitespace-nowrap">{{ DisplayDate::format($convoy->created_at, 'DD/MM/YYYY HH:mm') }}</td>
            </tr>
        @endforeach
    </x-admin.data-table>

    <p class="text-sm text-base-content/70">Aucune carte n’est affichée pour l’instant : les dernières positions de chaque véhicule figurent sur la fiche du convoi. La page ne s’actualise pas seule ; rechargez-la pour voir les nouveaux points.</p>
@endsection

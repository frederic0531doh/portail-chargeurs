@extends('layouts.admin', ['title' => 'Camions disponibles', 'breadcrumbs' => [['label' => 'Bourse de Fret', 'url' => route('admin.freight.index')], ['label' => 'Camions disponibles']]])

@php
    use App\Enums\TruckType;
    use App\Support\Admin\FreightRegister;
    use App\Support\DisplayDate;

    $exportQuery = collect(request()->query())->only(['statut', 'q', 'camion', 'du', 'au', 'tri', 'sens'])->filter(fn ($value) => is_string($value) && $value !== '')->all();
    $day = fn ($at) => DisplayDate::format($at, 'DD/MM/YYYY');
@endphp

@section('content')
    <x-admin.page-header eyebrow="Bourse de Fret" title="Camions disponibles" subtitle="Camions publiés par les transporteurs, les plus récents en tête. L’OIC peut retirer une publication disponible, avec un motif.">
        <a class="btn btn-outline btn-primary" href="{{ route('admin.freight.capacities.export', $exportQuery) }}"><x-admin.icon name="download" class="size-4" />Exporter (CSV)</a>
    </x-admin.page-header>

    @include('admin.freight.partials.nav')

    <x-admin.queue-tabs :statuses="$statuses" :counts="$counts" :current="$status?->value" />

    <x-admin.data-table id="camions" caption="Camions disponibles" :rows="$capacities" :sort="$sort" search="Transporteur, origine ou destination" empty="Aucune publication ne correspond à ces critères."
        :columns="['organization' => 'Transporteur', 'route' => 'Trajet', 'truck' => 'Camions', 'capacity' => 'Capacité', 'available_from' => ['label' => 'Disponibilité', 'sortable' => true], 'status' => 'Statut', 'created_at' => ['label' => 'Publié le', 'sortable' => true], 'open' => ['label' => 'Fiche', 'class' => 'w-px']]">
        <x-slot:filters>
            <x-admin.form-field name="camion" type="select" label="Type de camion" :value="$filters['camion']" :options="TruckType::options()" placeholder="Tous" />
            <x-admin.form-field name="du" type="date" label="Publiés du" :value="$filters['du']" />
            <x-admin.form-field name="au" type="date" label="au" :value="$filters['au']" />
        </x-slot:filters>
        @foreach ($capacities as $capacity)
            <tr>
                <th scope="row" class="min-w-40 break-words">{{ $capacity->organization->legal_name }}</th>
                <td class="min-w-40 break-words"><span class="whitespace-nowrap">{{ $capacity->origin }} →</span> <span class="whitespace-nowrap">{{ $capacity->destination ?? 'Toute destination' }}</span></td>
                <td class="whitespace-nowrap">{{ $capacity->trucks_count }} × {{ $capacity->truck_type?->label() ?? '—' }}</td>
                <td class="whitespace-nowrap">{{ FreightRegister::tonnes($capacity->capacity_t) ?? '—' }}</td>
                <td class="whitespace-nowrap">{{ $capacity->available_to ? 'Du '.$day($capacity->available_from).' au '.$day($capacity->available_to) : 'À partir du '.$day($capacity->available_from) }}</td>
                <td>
                    <x-admin.status-badge :status="$capacity->status" />
                    @if (FreightRegister::isModerated($capacity))<span class="block text-sm text-base-content/70 whitespace-nowrap">Par l’OIC</span>@endif
                </td>
                <td class="whitespace-nowrap">{{ DisplayDate::format($capacity->created_at, 'DD/MM/YYYY HH:mm') }}</td>
                <td><a class="btn btn-sm btn-ghost" href="{{ route('admin.freight.capacities.show', $capacity) }}">Voir<span class="sr-only"> les camions de {{ $capacity->organization->legal_name }} publiés le {{ DisplayDate::format($capacity->created_at, 'DD/MM/YYYY HH:mm') }}</span></a></td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection

@extends('layouts.admin', ['title' => 'Véhicules et boîtiers', 'breadcrumbs' => [['label' => 'Convois et géolocalisation', 'url' => route('admin.convoys.index')], ['label' => 'Véhicules et boîtiers']]])

@php
    use App\Http\Controllers\Admin\ConvoyVehicleController;
    use App\Support\Admin\RecordAction;
    use App\Support\DisplayDate;
@endphp

@section('content')
    <x-admin.page-header eyebrow="Convois et géolocalisation" title="Véhicules et boîtiers GPS"
        subtitle="Véhicules déclarés par les chargeurs. Seul l’OIC attribue un boîtier : le chargeur voit seulement si son véhicule est suivi." />

    @include('admin.convoys.partials.nav')

    <x-admin.data-table id="vehicules" caption="Véhicules" :rows="$vehicles" :sort="$sort" search="Immatriculation, structure ou boîtier" empty="Aucun véhicule ne correspond à ces critères."
        :columns="['plate' => ['label' => 'Immatriculation', 'sortable' => true], 'organization' => 'Structure', 'type' => 'Type', 'tracker' => 'Boîtier GPS', 'convoy' => 'Convoi en cours', 'created_at' => ['label' => 'Déclaré le', 'sortable' => true], 'action' => ['label' => 'Action', 'class' => 'w-px']]">
        <x-slot:filters>
            <x-admin.form-field name="boitier" type="select" label="Boîtier" :value="$tracker" :options="ConvoyVehicleController::TRACKER_FILTERS" placeholder="Tous" />
        </x-slot:filters>
        @foreach ($vehicles as $vehicle)
            @php
                $convoy = $vehicle->activeConvoys->first();
                $assign = RecordAction::permitted('boitier-'.$vehicle->uuid, $vehicle->isTracked() ? 'Modifier le boîtier' : 'Attribuer un boîtier',
                    route('admin.convoys.vehicles.tracker', $vehicle), $vehicle, 'assignTracker', 'neutral',
                    form: 'admin.convoys.partials.tracker-form', formData: ['vehicle' => $vehicle]);
            @endphp
            <tr>
                <th scope="row" class="whitespace-nowrap">{{ $vehicle->plate }}</th>
                <td class="min-w-40 break-words">{{ $vehicle->organization->legal_name }}</td>
                <td class="whitespace-nowrap">{{ $vehicle->type?->label() ?? '—' }}</td>
                <td class="whitespace-nowrap">
                    @if ($vehicle->isTracked())
                        <span class="font-mono">{{ $vehicle->tracker_id }}</span>
                    @else
                        <span class="text-base-content/70">Aucun</span>
                    @endif
                </td>
                <td class="whitespace-nowrap">
                    @if ($convoy)
                        <x-admin.record-link :record="$convoy" /> <x-admin.status-badge :status="$convoy->status" class="badge-sm" />
                    @else
                        <span class="text-base-content/70">Aucun</span>
                    @endif
                </td>
                <td class="whitespace-nowrap">{{ DisplayDate::format($vehicle->created_at, 'DD/MM/YYYY') }}</td>
                <td><div class="w-max"><x-admin.action-buttons :actions="[$assign]" size="sm" /></div></td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection

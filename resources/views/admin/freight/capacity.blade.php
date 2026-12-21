@php
    use App\Enums\FreightCapacityStatus;
    use App\Support\Admin\FreightRegister;
    use App\Support\DisplayDate;

    $status = $capacity->status;
    $day = fn ($at) => DisplayDate::format($at, 'DD/MM/YYYY');
    $title = 'Camions de '.$capacity->organization->legal_name;
    $details = [
        'Origine' => $capacity->origin,
        'Destination' => $capacity->destination ?? 'Toute destination',
        'Type de camion' => $capacity->truck_type?->label() ?? 'Non renseigné',
        'Nombre de camions' => $capacity->trucks_count,
        'Capacité' => FreightRegister::tonnes($capacity->capacity_t) ?? 'Non renseignée',
        'Disponible du' => $day($capacity->available_from),
        'Disponible au' => $day($capacity->available_to) ?? 'Sans date de fin',
        'Publié le' => DisplayDate::format($capacity->created_at, 'DD/MM/YYYY HH:mm'),
        'Publié par' => $capacity->creator?->name ?? 'Inconnu',
    ];
@endphp

@extends('layouts.admin', ['title' => $title, 'breadcrumbs' => [['label' => 'Bourse de Fret', 'url' => route('admin.freight.index')], ['label' => 'Camions disponibles', 'url' => route('admin.freight.capacities.index')], ['label' => $capacity->organization->legal_name]]])

@section('content')
    @include('admin.freight.partials.nav')

    <x-admin.record-layout eyebrow="Camions disponibles" :title="$title" :status="$status"
        :back="route('admin.freight.capacities.index')" back-label="Retour aux camions" aside-label="Modération des camions">

        @if ($status === FreightCapacityStatus::Cancelled && FreightRegister::isModerated($capacity))
            <div class="alert alert-warning items-start" role="note">
                <div class="min-w-0">
                    <p class="font-semibold">Camions retirés de la place de marché par l’OIC</p>
                    <p class="break-words whitespace-pre-line">Motif : {{ $capacity->cancellation_reason }}</p>
                </div>
            </div>
        @endif

        <x-admin.panel title="Camions">
            <dl class="grid gap-3 sm:grid-cols-2">
                @foreach ($details as $label => $value)
                    <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
        </x-admin.panel>

        <x-admin.panel title="Transporteur">
            <dl class="grid gap-3 sm:grid-cols-2">
                <div class="min-w-0 break-words">
                    <dt class="text-sm text-base-content/70">Raison sociale</dt>
                    <dd>
                        @can('admin.organizations')
                            <a class="link link-primary" href="{{ route('admin.organizations.show', $capacity->organization) }}">{{ $capacity->organization->legal_name }}</a>
                        @else
                            {{ $capacity->organization->legal_name }}
                        @endcan
                    </dd>
                </div>
                <div><dt class="text-sm text-base-content/70">Statut du compte</dt><dd><x-admin.status-badge :status="$capacity->organization->verification_status" /></dd></div>
                <div><dt class="text-sm text-base-content/70">Profil</dt><dd>{{ $capacity->organization->profile?->label() ?? 'Non renseigné' }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Compte contribuable (NCC)</dt><dd>{{ $capacity->organization->ncc }}</dd></div>
            </dl>
        </x-admin.panel>

        <x-admin.status-timeline :record="$capacity" title="Historique des statuts" />

        <x-slot:aside>
            <x-admin.action-panel :actions="$actions" title="Modération" :empty="match ($status) {
                FreightCapacityStatus::Taken => 'Le transporteur a indiqué que ces camions ne sont plus disponibles.',
                FreightCapacityStatus::Expired => 'La période de disponibilité est terminée.',
                FreightCapacityStatus::Cancelled => 'Ces camions ont été retirés par l’OIC. Le retrait est définitif.',
                default => null,
            }" />
        </x-slot:aside>
    </x-admin.record-layout>
@endsection

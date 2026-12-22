@extends('layouts.admin', ['title' => $parking->name, 'breadcrumbs' => [['label' => 'Parcs de stationnement', 'url' => route('admin.parking.index')], ['label' => 'Parcs, entrées et sorties', 'url' => route('admin.parking.sites.index')], ['label' => $parking->name]]])

@php
    use App\Enums\FieldRequestType;
    use App\Support\DisplayDate;

    $date = fn ($at) => DisplayDate::format($at, 'DD/MM/YYYY HH:mm');
    $unknown = '[à fournir]';
@endphp

@section('content')
    <x-admin.page-header :eyebrow="$parking->site->label()" :title="$parking->name">
        @can('manage', $parking)
            <a class="btn btn-neutral btn-outline" href="{{ route('admin.parking.sites.edit', $parking) }}">Modifier le parc</a>
        @endcan
        <a class="btn btn-neutral btn-outline" href="{{ route('admin.parking.sites.export', $parking) }}"><x-admin.icon name="download" class="size-4" />Exporter les passages (CSV)</a>
    </x-admin.page-header>

    @include('admin.field.partials.nav', ['type' => FieldRequestType::Parking])

    <div class="stats stats-vertical w-full border border-base-300 bg-base-100 sm:stats-horizontal">
        <div class="stat"><div class="stat-title">Camions présents</div><div class="stat-value tabular-nums">{{ $parking->occupied }}</div></div>
        <div class="stat"><div class="stat-title">Capacité</div><div class="stat-value tabular-nums">{{ $parking->capacity ?? $unknown }}</div></div>
        <div class="stat"><div class="stat-title">Places libres</div><div class="stat-value tabular-nums">{{ $parking->isFull() ? 'Complet' : ($parking->availableSpaces() ?? $unknown) }}</div></div>
        <div class="stat"><div class="stat-title">État</div><div class="stat-value text-2xl">{{ $parking->is_active ? 'Ouvert' : 'Fermé' }}</div><div class="stat-desc">Horaires : {{ $parking->opening_hours ?? $unknown }}</div></div>
    </div>

    @can('checkIn', $parking)
        <x-admin.panel title="Entrée d’un camion">
            @if (! $parking->is_active)
                <div class="alert alert-warning" role="note"><span class="font-medium">Ce parc est fermé : aucune entrée n’est possible.</span></div>
            @elseif ($parking->isFull())
                <div class="alert alert-warning" role="note"><span class="font-medium">Ce parc est complet : enregistrez d’abord une sortie.</span></div>
            @endif
            <form method="post" action="{{ route('admin.parking.sites.check-in', $parking) }}" class="flex flex-wrap items-end gap-3" data-once>
                @csrf
                <x-admin.form-field name="plate" label="Immatriculation" bag="checkin" required maxlength="20" autocomplete="off" class="uppercase" />
                <x-admin.form-field name="field_request" type="select" label="Réservation confirmée" bag="checkin" :options="$reservations->all()" placeholder="Sans réservation" />
                <button class="btn btn-accent font-bold">Enregistrer l’entrée</button>
            </form>
        </x-admin.panel>
    @endcan

    <x-admin.panel title="Camions dans le parc">
        @if ($inside->isEmpty())
            <p class="text-base-content/70">Aucun camion dans le parc.</p>
        @else
            <div class="overflow-x-auto">
                <table class="table table-zebra">
                    <caption class="sr-only">Camions dans le parc</caption>
                    <thead><tr><th scope="col">Immatriculation</th><th scope="col">Entré le</th><th scope="col">Réservation</th><th scope="col">Saisie par</th><th scope="col" class="w-px">Action</th></tr></thead>
                    <tbody>
                        @foreach ($inside as $stay)
                            <tr>
                                <th scope="row" class="whitespace-nowrap">{{ $stay->plate }}</th>
                                <td class="whitespace-nowrap">{{ $date($stay->checked_in_at) }}<span class="block text-sm text-base-content/70">depuis <x-admin.age-badge :since="$stay->checked_in_at" /></span></td>
                                <td>@if ($stay->fieldRequest)<x-admin.record-link :record="$stay->fieldRequest" />@else Sans réservation @endif</td>
                                <td>{{ $stay->agent?->name ?? '—' }}</td>
                                <td>
                                    @can('checkOut', $stay)
                                        <form method="post" action="{{ route('admin.parking.stays.check-out', $stay) }}" data-once>
                                            @csrf
                                            <button class="btn btn-sm btn-primary">Sortie<span class="sr-only"> du camion {{ $stay->plate }}</span></button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-admin.panel>

    <x-admin.panel title="Réservations confirmées pour aujourd’hui">
        @if ($today->isEmpty())
            <p class="text-base-content/70">Aucune réservation confirmée pour aujourd’hui.</p>
        @else
            <ul class="divide-y divide-base-300">
                @foreach ($today as $reservation)
                    <li class="flex flex-wrap items-baseline justify-between gap-x-4 py-2">
                        <span><x-admin.record-link :record="$reservation" /> — {{ $reservation->organization->legal_name }}</span>
                        <span class="text-sm text-base-content/70">{{ DisplayDate::format($reservation->requested_for, 'HH:mm') }} · {{ $reservation->details['trucks_count'] ?? '?' }} camion(s)</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-admin.panel>

    <x-admin.panel title="Historique des passages">
        @if ($history->isEmpty())
            <p class="text-base-content/70">Aucun camion sorti pour le moment.</p>
        @else
            <div class="overflow-x-auto">
                <table class="table table-zebra">
                    <caption class="sr-only">Historique des passages</caption>
                    <thead><tr><th scope="col">Immatriculation</th><th scope="col">Réservation</th><th scope="col">Entrée</th><th scope="col">Sortie</th></tr></thead>
                    <tbody>
                        @foreach ($history as $stay)
                            <tr>
                                <th scope="row" class="whitespace-nowrap">{{ $stay->plate }}</th>
                                <td>@if ($stay->fieldRequest)<x-admin.record-link :record="$stay->fieldRequest" />@else — @endif</td>
                                <td class="whitespace-nowrap">{{ $date($stay->checked_in_at) }}<span class="block text-sm text-base-content/70">{{ $stay->agent?->name }}</span></td>
                                <td class="whitespace-nowrap">{{ $date($stay->checked_out_at) }}<span class="block text-sm text-base-content/70">{{ $stay->checkedOutBy?->name }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($history->hasPages())
                <x-admin.pagination :paginator="$history" />
            @endif
        @endif
    </x-admin.panel>
@endsection

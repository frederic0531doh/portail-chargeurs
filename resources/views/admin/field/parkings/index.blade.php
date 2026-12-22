@extends('layouts.admin', ['title' => 'Parcs de stationnement', 'breadcrumbs' => [['label' => 'Parcs de stationnement', 'url' => route('admin.parking.index')], ['label' => 'Parcs, entrées et sorties']]])

@php
    use App\Enums\FieldRequestType;
    use App\Models\Parking;

    $unknown = '[à fournir]';
@endphp

@section('content')
    <x-admin.page-header eyebrow="Terrain" title="Parcs, entrées et sorties" subtitle="Ouvrez un parc pour enregistrer l’entrée ou la sortie d’un camion : l’occupation suit ces passages.">
        @can('manage', Parking::class)
            <a class="btn btn-accent font-bold" href="{{ route('admin.parking.sites.create') }}">Ajouter un parc</a>
        @endcan
    </x-admin.page-header>

    @include('admin.field.partials.nav', ['type' => FieldRequestType::Parking])

    <x-admin.data-table id="parcs" caption="Parcs de stationnement" :rows="$parkings" empty="Aucun parc enregistré."
        :columns="['name' => 'Parc', 'site' => 'Zone', 'occupied' => 'Camions présents', 'capacity' => 'Capacité', 'free' => 'Places libres', 'hours' => 'Horaires', 'today' => 'Réservations du jour', 'state' => 'État']">
        @foreach ($parkings as $parking)
            <tr>
                <th scope="row" class="min-w-40 break-words"><a class="link link-primary" href="{{ route('admin.parking.sites.show', $parking) }}">{{ $parking->name }}</a></th>
                <td>{{ $parking->site->label() }}</td>
                <td class="tabular-nums">{{ $parking->occupied }}</td>
                <td class="tabular-nums">{{ $parking->capacity ?? $unknown }}</td>
                <td class="tabular-nums">@if ($parking->isFull())<span class="badge badge-error font-semibold">Complet</span>@else{{ $parking->availableSpaces() ?? $unknown }}@endif</td>
                <td class="min-w-32 break-words">{{ $parking->opening_hours ?? $unknown }}</td>
                <td class="tabular-nums">{{ $today[$parking->id] ?? 0 }}</td>
                <td>@if ($parking->is_active)<span class="badge badge-success">Ouvert</span>@else<span class="badge">Fermé</span>@endif</td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection

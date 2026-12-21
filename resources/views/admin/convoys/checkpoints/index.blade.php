@extends('layouts.admin', ['title' => 'Points de contrôle et zones', 'breadcrumbs' => [['label' => 'Convois et géolocalisation', 'url' => route('admin.convoys.index')], ['label' => 'Points de contrôle et zones']]])

@section('content')
    <x-admin.page-header eyebrow="Convois et géolocalisation" title="Points de contrôle et zones"
        subtitle="Cercles autour d’un point : un passage est signalé quand un véhicule y entre ; une zone de destination déclenche l’arrivée automatique.">
        @can('create', \App\Models\Checkpoint::class)
            <a class="btn btn-accent font-bold" href="{{ route('admin.convoys.checkpoints.create') }}">Ajouter un point</a>
        @endcan
    </x-admin.page-header>

    @include('admin.convoys.partials.nav')

    <x-admin.data-table id="points" caption="Points de contrôle et zones" :rows="$checkpoints" empty="Aucun point de contrôle ni zone défini."
        :columns="['name' => 'Nom', 'kind' => 'Type', 'position' => 'Centre', 'radius' => 'Rayon', 'destinations' => 'Destination de', 'action' => ['label' => 'Action', 'class' => 'w-px']]">
        <x-slot:filters>
            <x-admin.form-field name="type" type="select" label="Type" :value="$kind?->value" :options="$kinds" placeholder="Tous" />
        </x-slot:filters>
        @foreach ($checkpoints as $checkpoint)
            @php($count = (int) ($destinations[$checkpoint->id] ?? 0))
            <tr>
                <th scope="row" class="min-w-40 break-words">{{ $checkpoint->name }}</th>
                <td class="whitespace-nowrap">{{ $checkpoint->kind->label() }}</td>
                <td>@include('admin.convoys.partials.position', ['lat' => $checkpoint->lat, 'lng' => $checkpoint->lng])</td>
                <td class="whitespace-nowrap tabular-nums">{{ number_format($checkpoint->radius_m, 0, ',', "\u{202F}") }} m</td>
                <td class="whitespace-nowrap">{{ $count === 0 ? '—' : ($count === 1 ? '1 convoi en cours' : $count.' convois en cours') }}</td>
                <td>
                    @can('update', $checkpoint)
                        <a class="btn btn-neutral btn-outline btn-sm" href="{{ route('admin.convoys.checkpoints.edit', $checkpoint) }}">Modifier<span class="sr-only"> {{ $checkpoint->name }}</span></a>
                    @endcan
                </td>
            </tr>
        @endforeach
    </x-admin.data-table>

    <p class="text-sm text-base-content/70">Aucun corridor n’est défini : les sorties de corridor ne sont pas détectées (tracé ou zones autorisées [à fournir] par l’OIC).</p>
@endsection

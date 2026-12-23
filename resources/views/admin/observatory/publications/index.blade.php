@extends('layouts.admin', ['title' => 'Observatoire', 'breadcrumbs' => [['label' => 'Observatoire']]])

@php
    use App\Support\Admin\PublicationState;
    use App\Support\Admin\ServiceSheet;
    use App\Support\DisplayDate;
@endphp

@section('content')
    <x-admin.page-header eyebrow="Accompagnement" title="Observatoire des Transports et de la Logistique"
        subtitle="Bulletins, études et rapports en PDF. Une publication est déposée non publiée et réservée aux chargeurs connectés.">
        @can('create', App\Models\ObservatoryPublication::class)
            <a class="btn btn-accent font-bold" href="{{ route('admin.observatory.publications.create') }}"><x-admin.icon name="plus" class="size-4" />Nouvelle publication</a>
        @endcan
    </x-admin.page-header>

    @include('admin.observatory.partials.nav', ['current' => 'publications'])

    <x-admin.queue-tabs :statuses="PublicationState::cases()" :counts="$counts" :current="$state?->value" />

    <x-admin.data-table id="publications" caption="Publications de l’Observatoire" :rows="$publications" search="Rechercher un titre"
        :empty="$filtered ? 'Aucune publication ne correspond à ces critères.' : 'Aucune publication déposée.'"
        :columns="['title' => 'Publication', 'kind' => 'Type', 'date' => 'Date de publication', 'visibility' => 'Visibilité', 'size' => 'Taille', 'state' => 'Statut', 'en' => 'Anglais']">
        <x-slot:filters>
            <x-admin.form-field name="type" type="select" label="Type" :value="$kind?->value" :options="$kinds" placeholder="Tous" />
        </x-slot:filters>
        @foreach ($publications as $publication)
            <tr>
                <th scope="row" class="min-w-56 break-words">
                    <a class="link link-hover font-semibold" href="{{ route('admin.observatory.publications.show', $publication) }}">{{ $publication->title_fr }}</a>
                </th>
                <td class="whitespace-nowrap">{{ $publication->kind->label() }}</td>
                <td class="whitespace-nowrap tabular-nums">{{ DisplayDate::format($publication->published_at, 'DD/MM/YYYY') ?? 'À la publication' }}</td>
                <td class="whitespace-nowrap">{{ $publication->is_public ? 'Visiteurs' : 'Chargeurs connectés' }}</td>
                <td class="whitespace-nowrap tabular-nums">{{ ServiceSheet::size($publication->size) ?? '—' }}</td>
                <td><x-admin.status-badge :status="PublicationState::of($publication)" /></td>
                <td>
                    @if (blank($publication->title_en))
                        <span class="badge badge-warning badge-outline badge-sm whitespace-nowrap">À fournir</span>
                    @else
                        <span class="badge badge-success badge-outline badge-sm whitespace-nowrap">Traduit</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection

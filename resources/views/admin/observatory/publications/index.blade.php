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

    @php($withdrawn = $state === PublicationState::Withdrawn)
    <x-admin.queue-tabs :statuses="PublicationState::cases()" :counts="$counts" :current="$state?->value" :total="PublicationState::total($counts)" />

    <x-admin.data-table id="publications" caption="Publications de l’Observatoire" :rows="$publications" search="Rechercher un titre"
        :empty="$filtered ? 'Aucune publication ne correspond à ces critères.' : 'Aucune publication déposée.'"
        :columns="['title' => 'Publication', 'kind' => 'Type', 'date' => 'Date de publication', 'visibility' => 'Visibilité', 'size' => 'Taille', 'state' => 'Statut', 'en' => 'Anglais', ...$withdrawn ? ['restore' => 'Retirée le'] : []]">
        <x-slot:filters>
            <x-admin.form-field name="type" type="select" label="Type" :value="$kind?->value" :options="$kinds" placeholder="Tous" />
        </x-slot:filters>
        @foreach ($publications as $publication)
            <tr>
                <th scope="row" class="min-w-56 break-words">
                    @if ($publication->trashed())
                        <span class="font-semibold">{{ $publication->title_fr }}</span>
                    @else
                        <a class="link link-hover font-semibold" href="{{ route('admin.observatory.publications.show', $publication) }}">{{ $publication->title_fr }}</a>
                    @endif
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
                @if ($withdrawn)
                    <td class="min-w-40">
                        <span class="block whitespace-nowrap tabular-nums">{{ DisplayDate::format($publication->deleted_at, 'DD/MM/YYYY HH:mm') }}</span>
                        @can('restore', $publication)
                            <button type="button" class="btn btn-sm btn-outline btn-primary mt-1" data-dialog-open="retablir-{{ $publication->uuid }}" aria-haspopup="dialog">Rétablir</button>
                            <x-admin.confirm-modal :id="'retablir-'.$publication->uuid" :title="'Rétablir « '.$publication->title_fr.' » ?'"
                                :action="route('admin.observatory.publications.restore', $publication)" submit="Rétablir" style="primary">
                                <p>La publication revient dans la liste, <strong>non publiée</strong> : personne ne la voit tant que vous ne la publiez pas de nouveau.</p>
                            </x-admin.confirm-modal>
                        @endcan
                    </td>
                @endif
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection

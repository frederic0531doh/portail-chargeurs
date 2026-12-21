@extends('layouts.admin', ['title' => 'Bourse de Fret', 'breadcrumbs' => [['label' => 'Bourse de Fret']]])

@php
    use App\Enums\TruckType;
    use App\Support\Admin\FreightRegister;
    use App\Support\DisplayDate;

    $exportQuery = collect(request()->query())->only(['statut', 'q', 'camion', 'du', 'au', 'tri', 'sens'])->filter(fn ($value) => is_string($value) && $value !== '')->all();
@endphp

@section('content')
    <x-admin.page-header eyebrow="Plateformes" title="Bourse de Fret" subtitle="Offres publiées par les chargeurs, les plus récentes en tête. L’OIC peut retirer une offre ouverte de la place de marché, avec un motif.">
        <a class="btn btn-outline btn-primary" href="{{ route('admin.freight.export', $exportQuery) }}"><x-admin.icon name="download" class="size-4" />Exporter (CSV)</a>
    </x-admin.page-header>

    @include('admin.freight.partials.nav')

    <x-admin.queue-tabs :statuses="$statuses" :counts="$counts" :current="$status?->value" />

    <x-admin.data-table id="offres" caption="Offres de fret" :rows="$offers" :sort="$sort" search="Référence, structure, trajet ou marchandise" empty="Aucune offre ne correspond à ces critères."
        :columns="['reference' => ['label' => 'Référence', 'sortable' => true], 'organization' => 'Structure', 'route' => 'Trajet', 'goods' => 'Marchandise', 'truck' => 'Camion', 'pickup_date' => ['label' => 'Enlèvement', 'sortable' => true], 'closing_at' => ['label' => 'Clôture', 'sortable' => true], 'proposals' => 'Propositions', 'status' => 'Statut', 'published_at' => ['label' => 'Publiée le', 'sortable' => true]]">
        <x-slot:filters>
            <x-admin.form-field name="camion" type="select" label="Type de camion" :value="$filters['camion']" :options="TruckType::options()" placeholder="Tous" />
            <x-admin.form-field name="du" type="date" label="Publiée du" :value="$filters['du']" />
            <x-admin.form-field name="au" type="date" label="au" :value="$filters['au']" />
        </x-slot:filters>
        @foreach ($offers as $offer)
            <tr>
                <th scope="row" class="whitespace-nowrap"><x-admin.record-link :record="$offer" /></th>
                <td class="min-w-40 break-words">{{ $offer->organization->legal_name }}</td>
                <td class="min-w-40 break-words"><span class="whitespace-nowrap">{{ $offer->origin ?? '—' }} →</span> <span class="whitespace-nowrap">{{ $offer->destination ?? '—' }}</span></td>
                <td class="min-w-40 break-words">
                    {{ $offer->goods_type ?? '—' }}
                    @if ($offer->weight_t !== null)<span class="block text-sm text-base-content/70 whitespace-nowrap">{{ FreightRegister::tonnes($offer->weight_t) }}</span>@endif
                </td>
                <td class="whitespace-nowrap">{{ $offer->truck_type?->label() ?? '—' }}</td>
                <td class="whitespace-nowrap">{{ DisplayDate::format($offer->pickup_date, 'DD/MM/YYYY') ?? '—' }}</td>
                <td class="whitespace-nowrap">{{ DisplayDate::format($offer->closing_at, 'DD/MM/YYYY HH:mm') ?? '—' }}</td>
                <td class="whitespace-nowrap tabular-nums">
                    {{ $offer->proposals_count }}
                    @if ($offer->pending_proposals_count)<span class="block text-sm text-base-content/70">dont {{ $offer->pending_proposals_count }} en attente</span>@endif
                </td>
                <td>
                    <x-admin.status-badge :status="$offer->status" />
                    @if (FreightRegister::isModerated($offer))<span class="block text-sm text-base-content/70 whitespace-nowrap">Retirée par l’OIC</span>@endif
                </td>
                <td class="whitespace-nowrap">{{ DisplayDate::format($offer->published_at ?? $offer->created_at, 'DD/MM/YYYY HH:mm') }}</td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection

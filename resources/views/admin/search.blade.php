@extends('layouts.admin', ['title' => 'Recherche', 'breadcrumbs' => [['label' => 'Recherche']]])

@php
    $min = \App\Support\Admin\ReferenceSearch::MIN_LENGTH;
    $what = auth()->user()->can('admin.dut') ? 'référence ou immatriculation' : 'référence';
    $what .= auth()->user()->can('admin.cards') ? ' ou numéro de carte' : '';
    $limit = \App\Support\Admin\ReferenceSearch::LIMIT;
@endphp

@section('content')
    <x-admin.page-header :title="'Recherche par '.$what" :subtitle="$term === '' ? null : 'Résultats pour « '.$term.' »'" />
    <x-admin.data-table caption="Dossiers trouvés" :rows="$results"
        :columns="['reference' => 'Référence', 'organization' => 'Structure', 'status' => 'Statut', 'created_at' => 'Créé le']"
        :empty="mb_strlen($term) < $min ? 'Saisissez au moins '.$min.' caractères : '.$what.'.' : 'Aucun dossier trouvé parmi ceux que vous pouvez consulter.'">
        @foreach ($results as $record)
            <tr>
                <th scope="row" class="whitespace-nowrap">
                    <x-admin.record-link :record="$record" />
                    @if ($record instanceof \App\Models\DutDocument && $record->tractor_plate)
                        <span class="block text-sm font-normal text-base-content/70">{{ implode(' · ', array_filter([$record->tractor_plate, $record->trailer_plate])) }}</span>
                    @endif
                </th>
                <td>{{ $record->organization?->legal_name ?? 'Invité' }}</td>
                <td><x-admin.status-badge :status="$record->currentStatus()" /></td>
                <td class="whitespace-nowrap">{{ \App\Support\DisplayDate::format($record->created_at, 'DD/MM/YYYY HH:mm') }}</td>
            </tr>
        @endforeach
    </x-admin.data-table>
    @if ($results->count() >= $limit)
        <p class="text-base-content/70">Seuls les {{ $limit }} premiers résultats sont affichés : précisez votre recherche.</p>
    @endif
@endsection

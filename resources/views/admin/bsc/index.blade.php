@extends('layouts.admin', ['title' => 'BSC', 'breadcrumbs' => [['label' => 'BSC']]])

@php
    use App\Actions\Bsc\AssignBscRequest;
    use App\Support\Admin\BscQueue;
    use App\Support\DisplayDate;

    $onlyMine = $agent === BscQueue::MINE;
@endphp

@section('content')
    <x-admin.page-header eyebrow="Plateformes" title="BSC" subtitle="Demandes à instruire d’abord, les plus anciennes en tête.">
        <a @class(['btn', 'btn-primary' => $onlyMine, 'btn-outline btn-primary' => ! $onlyMine]) @if ($onlyMine) aria-current="true" @endif
            href="{{ route('admin.bsc.index', $onlyMine ? [] : ['agent' => BscQueue::MINE]) }}">{{ $onlyMine ? 'Voir tous les dossiers' : 'Mes dossiers en cours : '.$mine }}</a>
    </x-admin.page-header>

    <x-admin.queue-tabs :statuses="$statuses" :counts="$counts" :current="$status?->value" />

    <x-admin.data-table id="bsc" caption="Demandes de BSC" :rows="$requests" :sort="$sort" search="Référence, structure ou connaissement" empty="Aucune demande de BSC ne correspond à ces critères."
        :columns="['reference' => ['label' => 'Référence', 'sortable' => true], 'organization' => 'Structure', 'eta' => ['label' => 'Arrivée prévue', 'sortable' => true], 'status' => 'Statut', 'assignee' => 'Instructeur', 'sent_at' => ['label' => 'Envoyé le', 'sortable' => true]]">
        <x-slot:filters>
            <x-admin.form-field name="agent" type="select" label="Instructeur" :value="$agent" :options="$agents" placeholder="Tous" />
        </x-slot:filters>
        @foreach ($requests as $bsc)
            <tr>
                <th scope="row" class="whitespace-nowrap">
                    <x-admin.record-link :record="$bsc" />
                    <span class="block text-sm font-normal text-base-content/70">{{ $bsc->bill_of_lading ? 'Connaissement '.$bsc->bill_of_lading : 'Connaissement non renseigné' }}</span>
                </th>
                <td class="min-w-48 break-words">{{ $bsc->organization->legal_name }}</td>
                <td class="whitespace-nowrap">{{ $bsc->eta?->format('d/m/Y') ?? '—' }}</td>
                <td>
                    <x-admin.status-badge :status="$bsc->status" />
                    @if ($bsc->documents_to_review_count && in_array($bsc->status, BscQueue::TO_INSTRUCT, true))
                        <span class="block text-sm whitespace-nowrap text-base-content/70">{{ $bsc->documents_to_review_count === 1 ? '1 pièce à contrôler' : $bsc->documents_to_review_count.' pièces à contrôler' }}</span>
                    @endif
                </td>
                <td>{{ $bsc->assignee?->name ?? '—' }}</td>
                <td class="whitespace-nowrap">
                    {{ DisplayDate::format($bsc->sent_at, 'DD/MM/YYYY') }}
                    @if (in_array($bsc->status, AssignBscRequest::OPEN, true))
                        <span class="block text-sm text-base-content/70">depuis <x-admin.age-badge :since="$bsc->sent_at" /></span>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection

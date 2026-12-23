@extends('layouts.admin', ['title' => 'Cartes du chargeur', 'breadcrumbs' => [['label' => 'Cartes du chargeur']]])

@php
    use App\Support\DisplayDate;

    $toProcess = $tab->isToProcess();
    $columns = [
        'organization' => 'Structure',
        'number' => 'Numéro',
        'status' => 'Statut',
        ...$toProcess ? ['request' => 'Demande', 'requested_at' => ['label' => 'Demandée depuis', 'sortable' => true]] : [],
        'expires_at' => ['label' => 'Échéance', 'sortable' => true],
    ];
@endphp

@section('content')
    <x-admin.page-header eyebrow="Chargeurs" title="Cartes du chargeur"
        subtitle="Demandes et renouvellements les plus anciens en tête. Tarif, durée de validité et format du numéro : [à fournir] par l’OIC.">
        <x-admin.action-buttons :actions="[$counter]" />
    </x-admin.page-header>

    <x-admin.queue-tabs :statuses="\App\Support\Admin\CardQueue::cases()" :counts="$counts" :current="$tab->value" :all="false" />

    <x-admin.data-table id="cartes" :caption="'Cartes du chargeur — '.$tab->label()" :rows="$cards" :sort="$sort" search="Numéro, structure ou NCC"
        empty="Aucune carte dans cet onglet." :columns="$columns">
        @foreach ($cards as $card)
            @php($daysLeft = $card->daysLeft())
            <tr>
                <th scope="row" class="min-w-48">
                    <a class="link link-primary break-words" href="{{ route('admin.cards.show', $card) }}">{{ $card->organization?->legal_name ?? 'Structure supprimée' }}</a>
                    @if ($card->organization?->ncc)<span class="block text-sm font-normal text-base-content/70">NCC {{ $card->organization->ncc }}</span>@endif
                </th>
                <td class="whitespace-nowrap">{{ $card->number ?? '—' }}</td>
                <td><x-admin.status-badge :status="$card->status" /></td>
                @if ($toProcess)
                    <td class="whitespace-nowrap">
                        {{ $card->isIssued() ? 'Renouvellement' : 'Première demande' }}
                        @if ($payments[$card->id] ?? null)
                            <span class="mt-1 block"><x-admin.status-badge :status="$payments[$card->id]" class="badge-sm" /></span>
                        @endif
                    </td>
                    <td><x-admin.age-badge :since="$card->requested_at" /></td>
                @endif
                <td class="whitespace-nowrap tabular-nums">
                    @if ($card->expires_at)
                        {{ DisplayDate::format($card->expires_at, 'DD/MM/YYYY') }}
                        <span @class(['block text-sm', 'font-semibold text-error' => $daysLeft < 0, 'font-semibold text-warning' => $daysLeft >= 0 && $card->status === \App\Enums\ShipperCardStatus::Expiring, 'text-base-content/70' => $daysLeft >= 0 && $card->status !== \App\Enums\ShipperCardStatus::Expiring])>
                            @include('admin.cards.partials.days-left', ['days' => $daysLeft])
                        </span>
                    @else
                        <span class="text-base-content/60">Non émise</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection

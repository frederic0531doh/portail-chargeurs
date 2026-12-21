@extends('layouts.admin', ['title' => 'Alertes des convois', 'breadcrumbs' => [['label' => 'Convois et géolocalisation', 'url' => route('admin.convoys.index')], ['label' => 'Alertes']]])

@php
    use App\Support\Admin\ConvoyAlertState;
    use App\Support\DisplayDate;

    $pending = $state === ConvoyAlertState::Pending;
    $columns = ['type' => 'Alerte', 'convoy' => 'Convoi', 'organization' => 'Structure', 'details' => 'Véhicule et lieu', 'occurred_at' => 'Survenue le']
        + ($pending ? ['action' => ['label' => 'Action', 'class' => 'w-px']] : ['acknowledged' => 'Acquittée']);
    $canAcknowledge = $pending && $alerts->getCollection()->contains(fn ($alert) => auth()->user()->can('acknowledge', $alert));
@endphp

@section('content')
    <x-admin.page-header eyebrow="Convois et géolocalisation" title="Alertes"
        subtitle="Arrêts prolongés et sorties de corridor, les plus anciens d’abord. Acquitter une alerte la retire de la file ; le chargeur n’en est pas prévenu." />

    @include('admin.convoys.partials.nav')

    @if ($convoy)
        <div class="alert border-base-300 bg-base-100" role="note">
            <span>Alertes du convoi <x-admin.record-link :record="$convoy" /> seulement.</span>
            <a class="link link-primary" href="{{ route('admin.convoys.alerts.index', ['etat' => $state->value]) }}">Voir toutes les alertes</a>
        </div>
    @endif

    <x-admin.queue-tabs :statuses="$states" :counts="$counts" :current="$state->value" param="etat" :all="false" />

    <x-admin.data-table id="alertes" caption="Alertes des convois" :rows="$alerts" :columns="$columns"
        :bulk-action="$canAcknowledge ? route('admin.convoys.alerts.acknowledge-many') : null"
        :empty="$pending ? 'Aucune alerte à traiter.' : 'Aucune alerte acquittée.'">
        <x-slot:bulk>
            <button class="btn btn-primary btn-sm">Acquitter la sélection</button>
        </x-slot:bulk>
        @foreach ($alerts as $alert)
            <tr>
                @if ($canAcknowledge)
                    <x-admin.row-select :value="$alert->id" :label="$alert->type->label().' du convoi '.$alert->convoy->reference" table="alertes" />
                @endif
                <th scope="row" class="whitespace-nowrap">{{ $alert->type->label() }}</th>
                <td class="whitespace-nowrap">
                    <x-admin.record-link :record="$alert->convoy" />
                    <x-admin.status-badge :status="$alert->convoy->status" class="badge-sm" />
                </td>
                <td class="min-w-40 break-words">{{ $alert->convoy->organization->legal_name }}</td>
                <td class="min-w-48">@include('admin.convoys.partials.event-details', ['event' => $alert, 'plates' => $plates])</td>
                <td class="whitespace-nowrap">
                    {{ DisplayDate::format($alert->occurred_at, 'DD/MM/YYYY HH:mm') ?? 'Date inconnue' }}
                    @if ($pending)<span class="block text-sm">il y a <x-admin.age-badge :since="$alert->occurred_at" /></span>@endif
                </td>
                @if ($pending)
                    <td>
                        @can('acknowledge', $alert)
                            <form method="post" action="{{ route('admin.convoys.alerts.acknowledge', $alert) }}" data-once>
                                @csrf
                                <button class="btn btn-primary btn-sm">Acquitter<span class="sr-only"> l’alerte {{ $alert->type->label() }} du convoi {{ $alert->convoy->reference }}</span></button>
                            </form>
                        @endcan
                    </td>
                @else
                    <td class="whitespace-nowrap">
                        {{ DisplayDate::format($alert->acknowledged_at, 'DD/MM/YYYY HH:mm') }}
                        <span class="block text-sm text-base-content/70">{{ $alert->acknowledgedBy?->name ?? 'Compte supprimé' }}</span>
                    </td>
                @endif
            </tr>
        @endforeach
    </x-admin.data-table>

    <p class="text-sm text-base-content/70">Aucune sortie de corridor n’est détectée tant que l’OIC n’a pas défini de corridor. Délai de traitement cible : [à fournir] par l’OIC.</p>
@endsection

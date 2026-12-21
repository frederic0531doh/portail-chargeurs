@extends('layouts.admin', ['title' => 'Clients de télématique', 'breadcrumbs' => [['label' => 'Convois et géolocalisation', 'url' => route('admin.convoys.index')], ['label' => 'Clients de télématique']]])

@php
    use App\Support\DisplayDate;
@endphp

@section('content')
    <x-admin.page-header eyebrow="Convois et géolocalisation" title="Clients de télématique"
        subtitle="Prestataires autorisés à envoyer les positions des boîtiers GPS. Chaque client a son propre jeton.">
        @can('create', \App\Models\ApiClient::class)
            <a class="btn btn-accent font-bold" href="{{ route('admin.convoys.telemetry.create') }}">Créer un client</a>
        @endcan
    </x-admin.page-header>

    @include('admin.convoys.partials.nav')

    <x-admin.data-table id="telematique" caption="Clients de télématique" :rows="$clients" empty="Aucun client de télématique."
        :columns="['name' => 'Nom', 'state' => 'État', 'created_at' => 'Créé le', 'action' => ['label' => 'Action', 'class' => 'w-px']]">
        @foreach ($clients as $client)
            <tr>
                <th scope="row" class="min-w-40 break-words">{{ $client->name }}</th>
                <td>
                    @if ($client->is_active)
                        <span class="badge badge-soft badge-success text-base-content"><span class="status status-success" aria-hidden="true"></span>Actif</span>
                    @else
                        <span class="badge badge-soft badge-neutral text-base-content"><span class="status status-neutral" aria-hidden="true"></span>Désactivé</span>
                    @endif
                </td>
                <td class="whitespace-nowrap">{{ DisplayDate::format($client->created_at, 'DD/MM/YYYY HH:mm') }}</td>
                <td>
                    @if ($client->is_active)
                        @can('deactivate', $client)
                            <button type="button" class="btn btn-error btn-outline btn-sm" data-dialog-open="desactiver-{{ $client->id }}" aria-haspopup="dialog">Désactiver<span class="sr-only"> {{ $client->name }}</span></button>
                            <x-admin.confirm-modal :id="'desactiver-'.$client->id" :title="'Désactiver « '.$client->name.' »'" :action="route('admin.convoys.telemetry.deactivate', $client)"
                                style="error" submit="Désactiver le client" dismiss="Ne pas désactiver"
                                warning="Son jeton sera aussitôt refusé et ne pourra pas être réactivé : il faudra créer un autre client. Les positions déjà reçues restent.">
                                <p>Les positions envoyées par ce prestataire ne seront plus reçues.</p>
                            </x-admin.confirm-modal>
                        @endcan
                    @endif
                </td>
            </tr>
        @endforeach
    </x-admin.data-table>

    <div class="alert border-base-300 bg-base-100" role="note">
        <span>Les positions sont reçues sur <code class="font-mono">POST /api/v1/telemetry/positions</code>, avec l’en-tête <code class="font-mono">Authorization: Bearer &lt;jeton&gt;</code>. Le prestataire de télématique reste à choisir par l’OIC.</span>
    </div>
@endsection

@extends('layouts.admin', ['title' => $offer->reference, 'breadcrumbs' => [['label' => 'Bourse de Fret', 'url' => route('admin.freight.index')], ['label' => $offer->reference]]])

@php
    use App\Enums\FreightOfferStatus;
    use App\Support\Admin\FreightRegister;
    use App\Support\DisplayDate;
    use App\Support\Money;

    $status = $offer->status;
    $missing = 'Non renseigné';
    $date = fn ($at) => DisplayDate::format($at, 'DD/MM/YYYY HH:mm');
    $details = [
        'Origine' => $offer->origin ?? $missing,
        'Destination' => $offer->destination ?? $missing,
        'Marchandise' => $offer->goods_type ?? $missing,
        'Tonnage' => FreightRegister::tonnes($offer->weight_t) ?? $missing,
        'Type de camion' => $offer->truck_type?->label() ?? $missing,
        'Date d’enlèvement' => DisplayDate::format($offer->pickup_date, 'DD/MM/YYYY') ?? $missing,
        'Clôture des propositions' => $date($offer->closing_at) ?? $missing,
        'Budget indicatif' => $offer->budget_xof === null ? 'Non indiqué' : Money::xof($offer->budget_xof),
        'Publiée le' => $date($offer->published_at) ?? ($status === FreightOfferStatus::Draft ? '—' : 'Date inconnue'),
    ];
    $awardedId = $offer->awarded_proposal_id;
@endphp

@section('content')
    @include('admin.freight.partials.nav')

    <x-admin.record-layout eyebrow="Offre de fret" :title="$offer->reference" :status="$status"
        :back="route('admin.freight.index')" back-label="Retour aux offres" aside-label="Modération de l’offre">

        @if ($status === FreightOfferStatus::Cancelled)
            <div class="alert alert-warning items-start" role="note">
                <div class="min-w-0">
                    <p class="font-semibold">{{ FreightRegister::isModerated($offer) ? 'Offre retirée de la place de marché par l’OIC' : 'Offre annulée par la structure' }}</p>
                    @if (FreightRegister::isModerated($offer))
                        <p class="break-words whitespace-pre-line">Motif : {{ $offer->cancellation_reason }}</p>
                    @endif
                </div>
            </div>
        @elseif ($status === FreightOfferStatus::Open && ! $offer->isReceivingProposals())
            <div class="alert alert-info" role="note">
                <span>La date de clôture est passée : l’offre ne reçoit plus de propositions et sera marquée expirée sous peu.</span>
            </div>
        @endif

        <x-admin.panel title="Offre">
            <dl class="grid gap-3 sm:grid-cols-2">
                @foreach ($details as $label => $value)
                    <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
                <div class="min-w-0 break-words sm:col-span-2">
                    <dt class="text-sm text-base-content/70">Description de la marchandise</dt>
                    <dd class="whitespace-pre-line">{{ $offer->goods_description ?? $missing }}</dd>
                </div>
            </dl>
        </x-admin.panel>

        <x-admin.panel title="Structure">
            <dl class="grid gap-3 sm:grid-cols-2">
                <div class="min-w-0 break-words">
                    <dt class="text-sm text-base-content/70">Raison sociale</dt>
                    <dd>
                        @can('admin.organizations')
                            <a class="link link-primary" href="{{ route('admin.organizations.show', $offer->organization) }}">{{ $offer->organization->legal_name }}</a>
                        @else
                            {{ $offer->organization->legal_name }}
                        @endcan
                    </dd>
                </div>
                <div><dt class="text-sm text-base-content/70">Statut du compte</dt><dd><x-admin.status-badge :status="$offer->organization->verification_status" /></dd></div>
                <div><dt class="text-sm text-base-content/70">Profil</dt><dd>{{ $offer->organization->profile?->label() ?? $missing }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Compte contribuable (NCC)</dt><dd>{{ $offer->organization->ncc }}</dd></div>
                <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Offre préparée par</dt><dd>{{ $offer->creator?->name ?? 'Inconnu' }}</dd></div>
            </dl>
        </x-admin.panel>

        <x-admin.panel :title="'Propositions ('.$offer->proposals->count().')'">
            @if ($offer->proposals->isEmpty())
                <p class="text-base-content/70">Aucune proposition reçue.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="table table-zebra">
                        <caption class="sr-only">Propositions reçues pour l’offre {{ $offer->reference }}</caption>
                        <thead>
                            <tr><th scope="col">Transporteur</th><th scope="col">Prix proposé</th><th scope="col">Camions</th><th scope="col">Statut</th><th scope="col">Déposée le</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($offer->proposals as $proposal)
                                <tr>
                                    <th scope="row" class="min-w-40 break-words font-normal">
                                        <span class="font-medium">{{ $proposal->organization?->legal_name ?? 'Structure supprimée' }}</span>
                                        @if ($proposal->id === $awardedId)<span class="badge badge-success badge-sm ml-1">Retenue</span>@endif
                                        @if ($proposal->message)
                                            <span class="block text-sm text-base-content/70 whitespace-pre-line">{{ $proposal->message }}</span>
                                        @endif
                                    </th>
                                    <td class="whitespace-nowrap tabular-nums">{{ Money::xof($proposal->price_xof) }}</td>
                                    <td class="tabular-nums">{{ $proposal->trucks_count }}</td>
                                    <td><x-admin.status-badge :status="$proposal->status" /></td>
                                    <td class="whitespace-nowrap">{{ $date($proposal->created_at) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="text-sm text-base-content/70">Les décisions sur les propositions appartiennent à la structure qui a publié l’offre.</p>
            @endif
        </x-admin.panel>

        <x-admin.status-timeline :record="$offer" title="Historique des statuts" />

        <x-slot:aside>
            <x-admin.action-panel :actions="$actions" title="Modération" :empty="match ($status) {
                FreightOfferStatus::Awarded => 'L’offre est attribuée : elle n’est plus sur la place de marché.',
                FreightOfferStatus::Closed => 'L’offre est clôturée : le transport est fait.',
                FreightOfferStatus::Expired => 'L’offre a expiré à sa date de clôture.',
                FreightOfferStatus::Cancelled => FreightRegister::isModerated($offer) ? 'L’offre a été retirée par l’OIC. Le retrait est définitif.' : 'L’offre a été annulée par la structure.',
                default => null,
            }" />
        </x-slot:aside>
    </x-admin.record-layout>
@endsection

@extends('pdf.layout')

@section('title', $bsc->reference)

@php
    $empty = '—';
    $number = fn ($value) => $value === null ? $empty : rtrim(rtrim(number_format((float) $value, 2, ',', ' '), '0'), ',');
    $port = fn (?string $code) => $code ? (isset(__('portail.ports')[$code]) ? __('portail.ports')[$code].' ('.$code.')' : $code) : $empty;
    $sections = [
        'Chargeur' => [
            'Raison sociale' => $bsc->organization->legal_name,
            'Compte contribuable (NCC)' => $bsc->organization->ncc,
        ],
        'Expédition' => [
            'Navire' => $bsc->vessel_name,
            'Numéro de voyage' => $bsc->voyage_number,
            'Connaissement' => $bsc->bill_of_lading,
            'Port de chargement' => $port($bsc->port_of_loading),
            'Port de déchargement' => $port($bsc->port_of_discharge),
            'Arrivée prévue' => $bsc->eta?->format('d/m/Y'),
            'Expéditeur' => $bsc->shipper_name,
            'Destinataire' => $bsc->consignee_name,
        ],
        'Marchandises' => [
            'Nature de la marchandise' => $bsc->goods_description,
            'Code SH' => $bsc->hs_code,
            'Conditionnement' => $bsc->packaging?->label(),
            'Nombre de conteneurs' => $bsc->containers_count,
            'Numéros de conteneurs' => implode(', ', $bsc->container_numbers ?? []),
            'Poids brut (kg)' => $number($bsc->gross_weight_kg),
            'Valeur FOB' => $bsc->fob_value === null ? null : $number($bsc->fob_value).' '.$bsc->currency,
        ],
        'Validation' => [
            'Validé le' => \App\Support\DisplayDate::format($bsc->validated_at, 'DD/MM/YYYY'),
            'Frais' => match ($bsc->fee_decision) {
                \App\Enums\BscFeeDecision::Waived => 'Sans frais',
                \App\Enums\BscFeeDecision::Charged => \App\Support\Money::xof((int) $bsc->amount_xof),
                null => null,
            },
        ],
    ];
@endphp

@section('content')
    <h1>Bordereau de Suivi de Cargaison</h1>
    <p class="reference">{{ $bsc->reference }}</p>
    @foreach ($sections as $title => $rows)
        <h2>{{ $title }}</h2>
        <table>
            @foreach ($rows as $label => $value)
                <tr><th>{{ $label }}</th><td>{{ filled($value) ? $value : $empty }}</td></tr>
            @endforeach
        </table>
    @endforeach
@endsection

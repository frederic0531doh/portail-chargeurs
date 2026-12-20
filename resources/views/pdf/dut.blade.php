@extends('pdf.layout')

@section('title', $dut->reference)

@php
    $empty = '—';
    $departure = $dut->departure_at?->copy()->setTimezone(config('portail.timezone'));
    $sections = [
        'Chargeur' => [
            'Raison sociale' => $dut->organization->legal_name,
            'Compte contribuable (NCC)' => $dut->organization->ncc,
        ],
        'Transport' => [
            'Transporteur' => $dut->carrier_name,
            'Immatriculation du tracteur' => $dut->tractor_plate,
            'Immatriculation de la remorque' => $dut->trailer_plate,
            'Chauffeur' => $dut->driver_name,
            'Téléphone du chauffeur' => $dut->driver_phone,
            'Permis de conduire' => $dut->driver_license,
        ],
        'Trajet' => [
            'Origine' => $dut->origin,
            'Destination' => $dut->destination,
            'Départ prévu' => $departure?->format($departure->format('H:i') === '00:00' ? 'd/m/Y' : 'd/m/Y H:i'), // minuit : saisi sans heure
        ],
        'Marchandise' => [
            'Nature de la marchandise' => $dut->goods_description,
            'Poids (kg)' => $dut->weight_kg === null ? null : rtrim(rtrim(number_format((float) $dut->weight_kg, 2, ',', ' '), '0'), ','),
            'BSC associé' => $dut->bscRequest?->reference,
        ],
    ];
@endphp

@section('content')
    <h1>Document Unique des Transports</h1>
    <p class="reference">{{ $dut->reference }}</p>
    <p>Émis le {{ \App\Support\DisplayDate::format($dut->issued_at, 'DD/MM/YYYY HH:mm') ?? $empty }}</p>
    @foreach ($sections as $title => $rows)
        <h2>{{ $title }}</h2>
        <table>
            @foreach ($rows as $label => $value)
                <tr><th>{{ $label }}</th><td>{{ filled($value) ? $value : $empty }}</td></tr>
            @endforeach
        </table>
    @endforeach
    <h2>Vérification</h2>
    <img src="{{ \App\Support\Dut\DutQrCode::dataUri($dut) }}" width="120" height="120" alt="">
    <p>Scannez ce code pour vérifier que le document est toujours valable.</p>
@endsection

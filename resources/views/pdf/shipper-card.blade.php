@extends('pdf.layout')

{{-- Gabarit minimal : habillage visuel (portail-web) et mentions officielles de la carte [à fournir] par l'OIC. --}}

@section('title', 'Carte du chargeur '.$card->number)

@section('content')
    <h1>Carte du chargeur</h1>
    <p class="reference">{{ $card->number }}</p>
    <table>
        <tr><th>Raison sociale</th><td>{{ $card->organization->legal_name }}</td></tr>
        <tr><th>Compte contribuable (NCC)</th><td>{{ $card->organization->ncc ?: '—' }}</td></tr>
        <tr><th>Émise le</th><td>{{ \App\Support\DisplayDate::format($card->issued_at, 'DD/MM/YYYY') ?? '—' }}</td></tr>
        <tr><th>Valable jusqu’au</th><td>{{ \App\Support\DisplayDate::format($card->expires_at, 'DD/MM/YYYY') ?? '—' }}</td></tr>
    </table>
    <h2>Vérification</h2>
    <img src="{{ \App\Support\ShipperCard\CardQrCode::dataUri($card) }}" width="120" height="120" alt="">
    <p>Scannez ce code pour vérifier que la carte est toujours valable.</p>
    <p>Mentions de la carte : [à fournir]</p>
@endsection

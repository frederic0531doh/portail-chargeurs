{{--
    Attestation de participation à une session de formation (dompdf). Modèle minimal provisoire : habillage, texte et
    signataire de l'attestation [à fournir] par l'OIC.
--}}
@extends('pdf.layout')

@php
    use App\Support\DisplayDate;

    $session = $registration->session;
    $period = DisplayDate::format($session->starts_at, 'DD/MM/YYYY')
        .($session->ends_at && ! $session->ends_at->isSameDay($session->starts_at) ? ' au '.DisplayDate::format($session->ends_at, 'DD/MM/YYYY') : '');
@endphp

@section('title', 'Attestation de participation '.$registration->reference)

@section('content')
    <h1>Attestation de participation</h1>
    <p class="reference">{{ $registration->reference }}</p>

    <table>
        <tr><th>Participant</th><td>{{ $registration->participant_name }}</td></tr>
        <tr><th>Structure</th><td>{{ $registration->organization->legal_name }}</td></tr>
        <tr><th>Formation</th><td>{{ $session->kind->label() }} — {{ $session->title_fr }}</td></tr>
        <tr><th>Lieu</th><td>{{ implode(', ', array_filter([$session->venue, $session->city])) }}</td></tr>
        <tr><th>Date</th><td>{{ $period ?: '—' }}</td></tr>
        <tr><th>Présence constatée le</th><td>{{ DisplayDate::format($registration->attended_at, 'DD/MM/YYYY') ?? '—' }}</td></tr>
    </table>

    <h2>Mentions</h2>
    <p>Texte officiel de l’attestation : [à fournir]</p>
    <p>Signataire et cachet : [à fournir]</p>
@endsection

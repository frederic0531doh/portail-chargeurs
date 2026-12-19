@extends('pdf.layout')

@section('title', 'Reçu de paiement')

@section('content')
    <h1>Reçu de paiement</h1>
    @if ($payment->provider === \App\Services\Payment\FakePaymentGateway::NAME)
        <div class="provisional">Paiement simulé — aucune somme n’a été versée</div>
    @endif
    <table>
        <tr><th>Structure</th><td>{{ $payment->organization->legal_name }}</td></tr>
        <tr><th>Dossier</th><td>{{ $payment->payable?->reference ?? '—' }}</td></tr>
        <tr><th>Montant</th><td>{{ \App\Support\Money::xof($payment->amount_xof) }}</td></tr>
        <tr><th>Payé le</th><td>{{ \App\Support\DisplayDate::format($payment->paid_at, 'DD/MM/YYYY') }}</td></tr>
        <tr><th>Identifiant du paiement</th><td>{{ $payment->uuid }}</td></tr>
        <tr><th>Référence du prestataire</th><td>{{ $payment->provider_reference ?? '—' }}</td></tr>
    </table>
@endsection

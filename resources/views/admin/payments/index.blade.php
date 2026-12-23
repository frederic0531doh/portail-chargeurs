@extends('layouts.admin', ['title' => 'Paiements', 'breadcrumbs' => [['label' => 'Paiements']]])

@php
    use App\Support\Admin\PaymentRecord;
    use App\Support\DisplayDate;
    use App\Support\Money;

    $date = fn ($value) => DisplayDate::format($value, 'DD/MM/YYYY HH:mm');
    $exportErrors = $errors->getBag('export');
@endphp

@section('content')
    <x-admin.page-header eyebrow="Finances" title="Paiements"
        subtitle="Transactions en ligne des chargeurs, les plus récentes en tête. Prestataire et procédure de remboursement : [à fournir] par l’OIC." />

    @if ($invalid)
        <div class="alert alert-warning" role="status"><span>Filtre ignoré, valeur non valide : {{ collect($invalid)->map(fn ($key) => ['status' => 'statut', 'type' => 'type de dossier', 'from' => 'du', 'to' => 'au', 'organization' => 'structure', 'provider' => 'prestataire', 'q' => 'recherche'][$key] ?? $key)->join(', ') }}.</span></div>
    @endif

    <x-admin.data-table id="paiements" caption="Paiements" :rows="$payments" search="Référence prestataire, du virement ou identifiant"
        :empty="$filters ? 'Aucun paiement ne correspond à ces critères.' : 'Aucun paiement enregistré.'"
        :columns="['reference' => 'Paiement', 'payable' => 'Dossier', 'organization' => 'Structure', 'amount' => ['label' => 'Montant', 'class' => 'text-right'], 'status' => 'Statut', 'dates' => 'Dates']">
        <x-slot:filters>
            <x-admin.form-field name="status" type="select" label="Statut" :value="$filters['status'] ?? null" :options="$statuses" placeholder="Tous" />
            <x-admin.form-field name="type" type="select" label="Type de dossier" :value="$filters['type'] ?? null" :options="$types" placeholder="Tous" />
            <x-admin.form-field name="from" type="date" label="Créé du" :value="$filters['from'] ?? null" />
            <x-admin.form-field name="to" type="date" label="au" :value="$filters['to'] ?? null" />
            <x-admin.form-field name="organization" type="select" label="Structure" :value="$filters['organization'] ?? null" :options="$organizations" placeholder="Toutes" />
            <x-admin.form-field name="provider" type="select" label="Prestataire" :value="$filters['provider'] ?? null" :options="$providers" placeholder="Tous" />
        </x-slot:filters>
        @foreach ($payments as $payment)
            @php($url = PaymentRecord::url($payment, auth()->user()))
            <tr>
                <th scope="row" class="whitespace-nowrap">
                    <a class="link link-primary" href="{{ route('admin.payments.show', $payment) }}">{{ PaymentRecord::reference($payment) }}</a>
                    <span class="block text-sm font-normal text-base-content/70">{{ $payment->provider ?? 'Prestataire [à fournir]' }}</span>
                </th>
                <td class="min-w-44 break-words">
                    @if ($url)
                        <a class="link link-primary" href="{{ $url }}">{{ PaymentRecord::label($payment) }}</a>
                    @else
                        {{ PaymentRecord::label($payment) }}
                    @endif
                    <span class="block text-sm text-base-content/70">{{ PaymentRecord::typeLabel($payment->payable_type) }}</span>
                </td>
                <td class="min-w-44 break-words">{{ $payment->organization?->legal_name ?? 'Structure supprimée' }}</td>
                <td class="whitespace-nowrap text-right tabular-nums">{{ Money::xof((int) $payment->amount_xof) }}</td>
                <td><x-admin.status-badge :status="$payment->status" /></td>
                <td class="whitespace-nowrap text-sm tabular-nums">
                    Créé le {{ $date($payment->created_at) }}
                    @if ($payment->paid_at)<span class="block">Payé le {{ $date($payment->paid_at) }}</span>@endif
                    @if ($payment->refunded_at)<span class="block">Remboursé le {{ $date($payment->refunded_at) }}</span>@endif
                </td>
            </tr>
        @endforeach
    </x-admin.data-table>

    @can('export', App\Models\Payment::class)
        <x-admin.panel title="Export comptable" id="export">
            <form method="get" action="{{ route('admin.payments.export') }}" class="flex flex-wrap items-end gap-3">
                @foreach (\Illuminate\Support\Arr::except($filters, ['from', 'to', 'q']) as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <x-admin.form-field name="from" id="export-du" type="date" label="Du" bag="export" :value="$filters['from'] ?? null" required />
                <x-admin.form-field name="to" id="export-au" type="date" label="Au" bag="export" :value="$filters['to'] ?? null" required />
                <button class="btn btn-primary"><x-admin.icon name="download" class="size-4" />Exporter en CSV</button>
            </form>
            <p class="text-sm text-base-content/70">
                Paiements créés pendant la période ({{ $maxDays }} jours au plus, dates d’Abidjan), avec les filtres de la liste
                (statut, type, structure, prestataire). Fichier CSV séparé par des points-virgules, lisible par Excel. Format comptable attendu : [à fournir] par l’OIC.
            </p>
        </x-admin.panel>
    @endcan
@endsection

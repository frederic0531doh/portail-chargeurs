@php
    use App\Enums\PaymentStatus;
    use App\Support\Admin\PaymentEventLabel;
    use App\Support\Admin\PaymentRecord;
    use App\Support\DisplayDate;
    use App\Support\Money;

    $date = fn ($value) => DisplayDate::format($value, 'DD/MM/YYYY HH:mm');
    $reference = PaymentRecord::reference($payment);
    $organization = $payment->organization;
@endphp

@extends('layouts.admin', ['title' => 'Paiement '.$reference, 'breadcrumbs' => [['label' => 'Paiements', 'url' => route('admin.payments.index')], ['label' => $reference]]])

@section('content')
    <x-admin.record-layout eyebrow="Paiement" :title="'Paiement '.$reference" :status="$payment->status"
        :back="route('admin.payments.index')" back-label="Retour aux paiements" aside-label="Remboursement et reçu">

        @if ($payment->status === PaymentStatus::Refunded)
            <div class="alert alert-info items-start" role="note">
                <div class="min-w-0">
                    <p class="font-semibold">Remboursement enregistré le {{ $date($payment->refunded_at) }}{{ $payment->refunder ? ' par '.$payment->refunder->name : '' }}</p>
                    <p class="break-words whitespace-pre-line">Motif : {{ $payment->refund_reason }}</p>
                    <p class="break-words">Référence du virement : <strong>{{ $payment->refund_reference }}</strong></p>
                    <p class="text-sm">Le statut du dossier n’a pas changé ; il ne se paie plus en ligne.</p>
                </div>
            </div>
        @endif

        <x-admin.panel title="Paiement">
            <dl class="grid gap-3 sm:grid-cols-2">
                <div><dt class="text-sm text-base-content/70">Montant</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::xof((int) $payment->amount_xof) }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Statut</dt><dd><x-admin.status-badge :status="$payment->status" /></dd></div>
                <div><dt class="text-sm text-base-content/70">Prestataire</dt><dd>{{ $payment->provider ?? '[à fournir]' }}</dd></div>
                <div class="min-w-0 break-all"><dt class="text-sm text-base-content/70">Référence du prestataire</dt><dd>{{ $payment->provider_reference ?? '—' }}</dd></div>
                <div class="min-w-0 break-all"><dt class="text-sm text-base-content/70">Identifiant</dt><dd class="text-sm">{{ $payment->uuid }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Commencé par</dt><dd>{{ $payment->creator?->name ?? '—' }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Créé le</dt><dd class="tabular-nums">{{ $date($payment->created_at) }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Payé le</dt><dd class="tabular-nums">{{ $date($payment->paid_at) ?? '—' }}</dd></div>
            </dl>
        </x-admin.panel>

        <x-admin.panel title="Dossier">
            <dl class="grid gap-3 sm:grid-cols-2">
                <div class="min-w-0 break-words">
                    <dt class="text-sm text-base-content/70">{{ PaymentRecord::typeLabel($payment->payable_type) }}</dt>
                    <dd>
                        @if ($payableUrl)
                            <a class="link link-primary font-medium" href="{{ $payableUrl }}">{{ PaymentRecord::label($payment) }}</a>
                        @else
                            {{ PaymentRecord::label($payment) }}
                        @endif
                    </dd>
                </div>
                <div><dt class="text-sm text-base-content/70">Statut du dossier</dt><dd>@if ($payment->payable && method_exists($payment->payable, 'currentStatus'))<x-admin.status-badge :status="$payment->payable->currentStatus()" />@else — @endif</dd></div>
                <div class="min-w-0 break-words sm:col-span-2">
                    <dt class="text-sm text-base-content/70">Structure</dt>
                    <dd>
                        @if ($organization && auth()->user()->can('admin.organizations'))
                            <a class="link link-primary" href="{{ route('admin.organizations.show', $organization) }}">{{ $organization->legal_name }}</a>
                        @else
                            {{ $organization?->legal_name ?? 'Structure supprimée' }}
                        @endif
                        @if ($organization?->ncc)<span class="block text-sm text-base-content/70">NCC {{ $organization->ncc }}</span>@endif
                    </dd>
                </div>
            </dl>
        </x-admin.panel>

        <x-admin.panel title="Journal du prestataire">
            @if ($journal->isEmpty())
                <p class="text-base-content/70">Aucun événement enregistré.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($journal as $event)
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <strong>{{ PaymentEventLabel::label($event) }}</strong>
                                <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $event->created_at->toIso8601String() }}">{{ $date($event->created_at) }}</time>
                            </div>
                            @foreach (PaymentEventLabel::details($event) as $detail)
                                <p class="break-words">{{ $detail }}</p>
                            @endforeach
                            <p class="text-sm text-base-content/70">Par {{ $event->user?->name ?? 'le prestataire ou le système' }} — {{ $event->channel->label() }}</p>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-admin.panel>

        <x-admin.status-timeline :record="$payment" title="Historique des statuts" />

        <x-slot:aside>
            <x-admin.action-panel :actions="$actions" title="Remboursement"
                :empty="$payment->status === PaymentStatus::Refunded ? 'Remboursement déjà enregistré.' : 'Seul un paiement confirmé peut être remboursé.'" />

            <x-admin.panel title="Reçu">
                @if ($hasReceipt)
                    @can('downloadReceipt', $payment)
                        <a class="btn btn-primary" href="{{ route('admin.payments.receipt', $payment) }}"><x-admin.icon name="download" class="size-4" />Télécharger le reçu</a>
                    @endcan
                @elseif (in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true))
                    <p class="text-sm">Reçu en préparation. Rechargez la page dans un instant.</p>
                @else
                    <p class="text-sm text-base-content/70">Le reçu est créé à la confirmation du paiement.</p>
                @endif
            </x-admin.panel>
        </x-slot:aside>
    </x-admin.record-layout>
@endsection

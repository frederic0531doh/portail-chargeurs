{{--
    Carte du chargeur et services d'accompagnement (App-CarteChargeur.dc.html). Carte branchée sur ShipperCard :
    visuel (numéro, structure, profil, validité, QR code) et encadré de statut (demande, refus, paiement, renouvellement,
    PDF), boutons selon CardAbilities et ShipperCardPolicy. Séminaires (#seminaires) : calendrier, inscription et
    inscriptions de la structure, boutons selon RegistrationAbilities. Observatoire (#observatoire) : publications
    visibles du chargeur et indicateurs. SYSANEV (#sysanev) : à venir.
--}}
@php
    use App\Enums\PaymentStatus;
    use App\Http\Controllers\Portail\Support\BscScreen;
    use App\Support\DisplayDate;
    use App\Support\Money;

    $issued = $card?->isIssued() ?? false;
    $openRequest = $card?->hasOpenRequest() ?? false;
    $isRenewal = $openRequest && $issued;
    $muted = in_array($state, ['expired', 'suspended', 'refused'], true) || ($issued && ! $card->isValid());
    $daysLeft = $card ? $screen->daysLeft($card) : null;
    $amount = $openRequest ? $card->amountDue() : null;
    // Raisons affichées là où le titulaire aurait un bouton : demande, paiement dû, renouvellement possible.
    $showBlockers = in_array($state, ['none', 'refused'], true) || ($amount !== null && ! $isPaid) || (in_array($state, ['active', 'expiring', 'expired'], true) && ! $openRequest);
    // Dernière demande de renouvellement close par l'OIC (motif effacé à la demande suivante).
    $renewalClosed = $issued && ! $openRequest && $state !== 'refused' && filled($card->refusal_reason);
    $hasActions = $canRequest || ($can && ($can['can_request_renewal'] || $can['can_pay'])) || $pdfReady || $receipt;
@endphp
@extends('layouts.portail-app', ['active' => 'carte', 'title' => __('portail.services.carte')])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.footer.support')" :title="__('portail.app.card')" />

    <div class="cc-top">
        {{-- Visuel de la carte --}}
        <div @class(['ep-dark', 'cc-card', 'cc-card--muted' => $muted]) role="group" aria-label="{{ __('portail.card.visual.eyebrow') }}">
            <div class="cc-card-head">
                <img src="{{ asset('images/portail/logo-oic-blanc.png') }}" alt="{{ __('portail.oic') }}" class="cc-logo">
                <span class="mx-eyebrow cc-eyebrow">{{ __('portail.card.visual.eyebrow') }}</span>
            </div>
            <div class="cc-card-body">
                <div class="cc-id">
                    <span class="cc-name">{{ $organization->legal_name }}</span>
                    <span class="cc-number">{{ filled($card?->number) ? __('portail.card.visual.number', ['number' => $card->number]) : __('portail.card.visual.number_pending') }}</span>
                    <span class="cc-meta">{{ implode(' · ', array_filter([$organization->profile?->label(), $screen->validity($card)])) }}</span>
                    @if ($card)
                        <span class="cc-badges"><x-portail.status-badge :status="$card->status" />@if ($daysLeft)<span class="cc-days">{{ $daysLeft }}</span>@endif</span>
                    @endif
                </div>
                @if ($qrCode)
                    <img src="{{ $qrCode }}" alt="{{ __('portail.card.visual.qr_alt', ['number' => $card->number]) }}" class="cc-qr" width="120" height="120">
                @else
                    <span class="cc-qr cc-qr--empty">{{ __('portail.card.visual.qr_pending') }}</span>
                @endif
            </div>
            <span aria-hidden="true" class="cc-stripes"><span></span><span></span><span></span></span>
        </div>

        {{-- Statut, demande et paiement --}}
        <section class="ep-card cc-status" id="paiement" aria-labelledby="cc-status">
            <span class="cc-status-head">
                <h2 class="ep-h3" id="cc-status">{{ __('portail.card.status_title') }}</h2>
                @if ($card)
                    <x-portail.status-badge :status="$card->status" />
                @else
                    <x-portail.status-badge color="draft" :label="__('portail.card.none_label')" />
                @endif
            </span>

            <p class="ep-sm cc-state">{{ __('portail.card.states.'.($isRenewal && $state !== 'suspended' ? 'renewal' : $state)) }}</p>
            @if ($state === 'suspended')
                <p class="dc-reason">{{ filled($card->suspension_reason) ? __('portail.card.reason', ['reason' => $card->suspension_reason]) : __('portail.card.reason_missing') }}</p>
            @endif
            @if ($state === 'refused')
                <p class="dc-reason">{{ filled($card->refusal_reason) ? __('portail.card.reason', ['reason' => $card->refusal_reason]) : __('portail.card.reason_missing') }}</p>
            @endif
            @if ($renewalClosed)
                <p class="ep-sm">{{ __('portail.card.renewal_closed') }}</p>
                <p class="dc-reason">{{ __('portail.card.reason', ['reason' => $card->refusal_reason]) }}</p>
            @endif

            <dl class="cc-dl">
                @if ($issued)
                    <dt>{{ __('portail.card.fields.issued') }}</dt><dd>{{ DisplayDate::format($card->issued_at) ?? '—' }}</dd>
                    <dt>{{ __('portail.card.fields.expires') }}</dt><dd>{{ DisplayDate::format($card->expires_at) ?? '—' }}</dd>
                    @if ($daysLeft)<dt>{{ __('portail.card.fields.days_left') }}</dt><dd>{{ $daysLeft }}</dd>@endif
                @endif
                @if ($openRequest)
                    <dt>{{ __('portail.card.fields.requested') }}</dt><dd>{{ BscScreen::moment($card->requested_at) }}</dd>
                @endif
                <dt>{{ __('portail.card.fields.users') }}</dt><dd>{{ trans_choice('portail.card.users_count', $members) }}</dd>
                <dt>{{ __('portail.card.fields.documents') }}</dt><dd>{{ $documents }}</dd>
            </dl>

            @if ($openRequest && $state !== 'suspended')
                @if ($isPaid)
                    <p class="ep-sm cc-request">{{ __('portail.card.request.paid') }}</p>
                @elseif ($amount !== null)
                    <p class="ep-txt cc-request">{{ __('portail.card.request.to_pay') }} <b>{{ Money::xof($amount) }}</b>. {{ __('portail.card.request.to_pay_text') }}</p>
                    @if ($payment?->status === PaymentStatus::Failed)<p class="dc-refusal">{{ __('portail.bsc.payment.failed') }}</p>@endif
                    @if ($payment?->status === PaymentStatus::Pending && ! $simulated)<p class="ep-sm">{{ __('portail.bsc.payment.pending') }}</p>@endif
                @else
                    <p class="ep-sm cc-request">{{ __('portail.card.request.no_fee') }} <span lang="fr">[à fournir]</span></p>
                @endif
            @endif

            @if ($showBlockers)
                @foreach ($blockers as $text)<p class="dc-blocked">{{ $text }}</p>@endforeach
            @endif

            @if ($hasActions)
                <div class="dc-actions cc-actions">
                    @if ($canRequest)
                        <form method="post" action="{{ route('app.card.store') }}" data-once>
                            @csrf
                            <x-portail.creation-fields />
                            <x-portail.pill type="submit" icon="arrow">{{ __('portail.card.actions.'.($state === 'refused' ? 'request_again' : 'request')) }}</x-portail.pill>
                        </form>
                    @endif
                    @if ($can && $can['can_request_renewal'])
                        <form method="post" action="{{ route('app.card.renew') }}" data-once>
                            @csrf
                            <x-portail.creation-fields />
                            <x-portail.pill type="submit" icon="arrow">{{ __('portail.card.actions.renew') }}</x-portail.pill>
                        </form>
                    @endif
                    @if ($can && $can['can_pay'])
                        <form method="post" action="{{ route('app.card.pay') }}" data-once>
                            @csrf
                            <x-portail.creation-fields />
                            <x-portail.pill type="submit" icon="arrow">{{ __('portail.card.actions.'.($payment?->status === PaymentStatus::Pending ? 'pay_again' : 'pay')) }}</x-portail.pill>
                        </form>
                    @endif
                    @if ($pdfReady)
                        <x-portail.pill variant="line" :href="$screen->pdfUrl()">{{ __('portail.card.actions.pdf') }}</x-portail.pill>
                    @endif
                    @if ($receipt)
                        <x-portail.pill variant="line" :href="$receipt">{{ __('portail.card.actions.receipt') }}</x-portail.pill>
                    @endif
                </div>
            @endif

            @if ($can && $can['can_download_pdf'] && ! $pdfReady)
                <p class="ep-sm">{{ __('portail.card.pdf_pending') }}</p>
            @elseif ($issued && ! $card->hasDocument())
                <p class="ep-sm">{{ __('portail.card.pdf_unavailable') }}</p>
            @endif
            @if ($isPaid && ! $receipt && $payment?->status === PaymentStatus::Paid)
                <p class="ep-sm">{{ __('portail.bsc.payment.receipt_pending') }}</p>
            @endif

            @if ($simulated)
                <div class="dc-simulated">
                    <p class="ep-label">{{ __('portail.bsc.payment.simulated') }}</p>
                    <p class="ep-sm">{{ __('portail.bsc.payment.simulated_text') }}</p>
                    @if (app()->isLocal())
                        <p class="ep-sm">{{ __('portail.bsc.payment.simulated_command') }}</p>
                        <code tabindex="0">php artisan portail:simulate-payment {{ $payment->uuid }}</code>
                    @endif
                </div>
            @endif

            @if ($card?->verificationUrl())
                <a href="{{ route('verify.card', $card->qr_token) }}" class="ep-go">{{ __('portail.card.actions.verify') }}</a>
            @endif

            @if ($fee === null)
                <span class="ep-xs">{{ __('portail.card.terms') }}</span>
            @else
                <span class="ep-xs">{{ __('portail.card.fee', ['amount' => Money::xof($fee)]) }} · {{ $months === null ? __('portail.card.validity_missing') : trans_choice('portail.card.validity', $months) }}</span>
            @endif
        </section>
    </div>

    {{-- SYSANEV : à venir, l'OIC n'a pas choisi son mode d'intégration. Aperçu chiffré de la maquette non repris. --}}
    <x-portail.draft-notice>{{ __('portail.card.later') }}</x-portail.draft-notice>
    <section id="sysanev" class="ep-dark cc-sysanev" aria-labelledby="cc-sysanev">
        <span class="cc-sysanev-tag"><span class="cc-badge">{{ __('portail.services.sysanev') }}</span><span class="mx-eyebrow">{{ __('portail.card.sysanev.eyebrow') }}</span></span>
        <h2 class="ep-h3" id="cc-sysanev">{{ __('portail.card.sysanev.title') }}</h2>
        <p class="ep-sm">{{ __('portail.card.sysanev.text') }}</p>
        <p class="ep-sm"><b>{{ __('portail.app.soon') }}</b> · {{ __('portail.app.soon_text') }}</p>
    </section>

    <div class="cc-bottom">
        @include('portail.app.card.seminars')
        @include('portail.app.card.observatory')
    </div>
@endsection

{{-- Dossier d'un BSC. Sans source dans la maquette : mêmes éléments que App-Documents.dc.html. Les boutons suivent BscAbilities. --}}
@php
    use App\Enums\BscStatus;
    use App\Enums\PaymentStatus;
    use App\Http\Controllers\Portail\Support\BscScreen;

    $status = $bsc->status;
    $steps = __('portail.bsc_steps');
    $reason = match ($status) {
        BscStatus::Incomplete => $bsc->complement_reason,
        BscStatus::Rejected => $bsc->rejection_reason,
        default => null,
    };
    $isPaid = in_array($payment?->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true);
    $receipt = $isPaid ? $screen->receiptUrl($bsc, $payment) : null;
@endphp
@extends('layouts.portail-app', ['active' => 'bsc', 'title' => $bsc->reference])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.services.bsc')" :title="$bsc->reference" :text="BscScreen::route($bsc)">
        <a href="{{ route('app.bsc.index') }}" class="ep-go">{{ __('portail.actions.back') }}</a>
    </x-portail.page-title>
    <x-portail.other-organization :organization="$bsc->organization" />

    @if ($errors->any())
        <div class="flash flash--error" role="alert"><ul class="dc-errors">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
    @endif

    <section class="ep-panel dc-next" id="paiement" aria-labelledby="suite">
        <div class="dc-next-text">
            <x-portail.status-badge :status="$status" />
            <h2 class="ep-h3" id="suite">{{ __('portail.bsc.next')[$status->value] }}</h2>
            @if (filled($reason))<p class="dc-reason">{{ __('portail.dashboard.reason', ['reason' => $reason]) }}</p>@endif
            @if ($can['can_duplicate'])<p class="ep-txt" id="refaire">{{ __('portail.bsc.duplicate_text') }}</p>@endif
            @if ($status === BscStatus::AwaitingPayment)
                <p class="ep-txt">{{ __('portail.bsc.fees.due') }} <b>{{ $screen->fee($bsc) }}</b></p>
                @if ($payment?->status === PaymentStatus::Failed)<p class="dc-refusal">{{ __('portail.bsc.payment.failed') }}</p>@endif
                @if ($payment?->status === PaymentStatus::Pending && ! $simulated)<p class="ep-sm">{{ __('portail.bsc.payment.pending') }}</p>@endif
            @endif
            @if ($status === BscStatus::Validated && ! $pdfReady)<p class="ep-txt">{{ __('portail.bsc.pdf_pending') }}</p>@endif
            @foreach ($blockers as $text)<p class="dc-blocked">{{ $text }}</p>@endforeach
            @if ($blockers && ! $bsc->organization->isVerified() && $bsc->organization->is(auth()->user()->currentOrganization()))<p class="ep-sm"><a href="{{ route('app.organization') }}#statut">{{ __('portail.organization.open') }}</a></p>@endif
        </div>

        <div class="dc-actions">
            @if ($can['can_edit'])
                <x-portail.pill :href="route('app.bsc.step', [$bsc, $status === BscStatus::Draft ? $screen->resumeStep($bsc) : 3])" icon="arrow">{{ __('portail.bsc.actions.'.($status === BscStatus::Draft ? 'resume_request' : 'complete')) }}</x-portail.pill>
            @endif
            @if ($status === BscStatus::Incomplete && $can['can_edit'] && $can['can_submit'])
                <x-portail.pill variant="line" :href="route('app.bsc.step', [$bsc, 5])">{{ __('portail.bsc.actions.review') }}</x-portail.pill>
            @endif
            @if ($can['can_pay'])
                <form method="post" action="{{ route('app.bsc.pay', $bsc) }}" data-once>
                    @csrf
                    <input type="hidden" name="cle" value="{{ Str::uuid() }}" autocomplete="off">
                    <x-portail.pill type="submit" icon="arrow">{{ __('portail.bsc.actions.'.($payment?->status === PaymentStatus::Pending ? 'pay_again' : 'pay')) }}</x-portail.pill>
                </form>
            @endif
            @if ($pdfReady)
                <x-portail.pill :href="$screen->fileUrl('app.bsc.pdf', $bsc)" icon="download">{{ __('portail.bsc.actions.download_bsc') }}</x-portail.pill>
            @endif
            @if ($can['can_duplicate'])
                <form method="post" action="{{ route('app.bsc.duplicate', $bsc) }}" data-once>
                    @csrf
                    {{-- Reconnaît un formulaire envoyé deux fois : un seul brouillon est créé. --}}
                    <input type="hidden" name="cle" value="{{ Str::uuid() }}" autocomplete="off">
                    <x-portail.pill type="submit" icon="arrow" aria-describedby="refaire">{{ __('portail.bsc.actions.duplicate') }}</x-portail.pill>
                </form>
            @endif
            @if ($status === BscStatus::Rejected)
                <x-portail.pill variant="line" :href="route('help')">{{ __('portail.help.contact') }}</x-portail.pill>
            @endif
        </div>

        @if ($simulated)
            <div class="dc-simulated">
                <p class="ep-label">{{ __('portail.bsc.payment.simulated') }}</p>
                <p class="ep-sm">{{ __('portail.bsc.payment.simulated_text') }}</p>
                @if (app()->isLocal())
                    <p class="ep-sm">{{ __('portail.bsc.payment.simulated_command') }}</p>
                    <code tabindex="0">php artisan portail:simulate-payment {{ $payment->uuid }}</code>
                    <p class="ep-xs">{{ __('portail.bsc.payment.simulated_more') }}</p>
                @endif
            </div>
        @endif
    </section>

    <div class="dc-columns">
        <div class="dc-main dc-stack">
            @foreach ([1, 2] as $number)
                <section class="ep-card" aria-labelledby="infos-{{ $number }}">
                    <h2 class="ep-h3" id="infos-{{ $number }}">{{ $steps[$number - 1] }}</h2>
                    @include('portail.app.documents.bsc-details', ['details' => $screen->details($bsc, $number), 'todo' => $can['can_edit']])
                </section>
            @endforeach
            <section class="ep-card" aria-labelledby="pieces">
                <h2 class="ep-h3" id="pieces">{{ $steps[2] }}</h2>
                @include('portail.app.documents.bsc-files', ['removable' => false])
            </section>
        </div>

        <div class="dc-aside">
            <section class="ep-card" aria-labelledby="frais">
                <h2 class="ep-h4" id="frais">{{ __('portail.bsc.fees.heading') }}</h2>
                <dl class="dc-dl">
                    <dt>{{ __('portail.bsc.fees.amount') }}</dt><dd>{{ $screen->fee($bsc) }}</dd>
                    @if ($payment)
                        <dt>{{ __('portail.bsc.payment.label') }}</dt><dd><x-portail.status-badge :status="$payment->status" /></dd>
                        @if ($payment->paid_at)<dt>{{ __('portail.bsc.payment.paid_at') }}</dt><dd>{{ BscScreen::moment($payment->paid_at) }}</dd>@endif
                    @endif
                </dl>
                @if ($receipt)
                    <a href="{{ $receipt }}" class="ep-go">{{ __('portail.bsc.actions.receipt') }} <x-portail.icon name="download" size="16" stroke="2" /></a>
                @elseif ($isPaid)
                    <p class="ep-sm">{{ __('portail.bsc.payment.receipt_pending') }}</p>
                @endif
            </section>

            @if ($status === BscStatus::Validated)
                <section class="ep-card" aria-labelledby="validation">
                    <h2 class="ep-h4" id="validation">{{ $steps[4] }}</h2>
                    <dl class="dc-dl">
                        @if ($bsc->validated_at)<dt>{{ __('portail.bsc.validated_at') }}</dt><dd>{{ BscScreen::moment($bsc->validated_at) }}</dd>@endif
                        @if ($guceStatus = $bsc->guceStatusForShipper())<dt>{{ __('portail.bsc.guce') }}</dt><dd>{{ $guceStatus->label() }}</dd>@endif
                        @if ($bsc->guce_reference)<dt>{{ __('portail.bsc.guce_reference') }}</dt><dd>{{ $bsc->guce_reference }}</dd>@endif
                    </dl>
                </section>
            @endif

            <section class="ep-card" aria-labelledby="historique">
                <h2 class="ep-h4" id="historique">{{ __('portail.bsc.history.title') }}</h2>
                <ol class="dc-history">
                    @foreach ($screen->history($bsc) as $event)
                        <li>
                            <b>{{ $event['label'] }}</b>
                            <span class="ep-xs">{{ $event['date'] }} · {{ $event['by'] }}</span>
                            @if (filled($event['comment']))<p class="ep-sm">{{ $event['comment'] }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            </section>

            @if ($can['can_cancel'])
                {{-- Confirmation sans JavaScript. --}}
                <details class="dc-cancel">
                    <summary>{{ __('portail.bsc.actions.cancel') }}</summary>
                    <form method="post" action="{{ route('app.bsc.cancel', $bsc) }}" data-once>
                        @csrf
                        <p class="ep-sm">{{ __('portail.bsc.cancel_text') }}</p>
                        <x-portail.pill variant="line" type="submit" small>{{ __('portail.bsc.actions.cancel_confirm') }}</x-portail.pill>
                    </form>
                </details>
            @endif

            <div class="ep-dark">
                <h2 class="ep-num-label">{{ __('portail.nav.help') }}</h2>
                <p class="ep-sm">{{ __('portail.bsc.help_text') }}</p>
                <a href="{{ route('services.show', 'bsc') }}" class="ep-go">{{ __('portail.bsc.sheet') }}</a>
                <a href="{{ route('help') }}" class="ep-go">{{ __('portail.help.contact') }}</a>
            </div>
        </div>
    </div>
@endsection

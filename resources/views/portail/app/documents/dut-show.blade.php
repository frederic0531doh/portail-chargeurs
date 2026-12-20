{{-- Fiche d'un DUT. Sans source dans la maquette : mêmes éléments que la fiche d'un BSC. Les boutons suivent DutAbilities. --}}
@php
    use App\Enums\DutStatus;
    use App\Http\Controllers\Portail\Support\BscScreen;
    use App\Http\Controllers\Portail\Support\DutScreen;
    use App\Http\Controllers\Portail\Support\FileHistory;
    use App\Support\Dut\DutQrCode;

    $status = $dut->status;
    $isDraft = $status === DutStatus::Draft;
    $qrCode = $dut->hasPdf() ? DutQrCode::dataUri($dut) : null;
    $follow = array_filter([
        'issued' => $dut->issued_at,
        'departed' => $departedAt,
        'arrived' => $dut->arrived_at,
    ]);
@endphp
@extends('layouts.portail-app', ['active' => 'dut', 'title' => $dut->reference])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.services.dut')" :title="$dut->reference" :text="DutScreen::route($dut)">
        <a href="{{ route('app.dut.index') }}" class="ep-go">{{ __('portail.actions.back') }}</a>
    </x-portail.page-title>
    <x-portail.other-organization :file="$dut" />

    <section class="ep-panel dc-next" aria-labelledby="suite">
        <div class="dc-next-text">
            <x-portail.status-badge :status="$status" />
            <h2 class="ep-h3" id="suite">{{ __('portail.dut.next')[$status->value] }}</h2>
            @if ($status === DutStatus::Cancelled)
                @if (filled($dut->cancellation_reason))<p class="dc-reason">{{ __('portail.dashboard.reason', ['reason' => $dut->cancellation_reason]) }}</p>@endif
                <p class="ep-txt">{{ __('portail.dut.cancelled_text') }}</p>
            @endif
            @if ($dut->hasPdf() && ! $pdfReady)<p class="ep-txt">{{ __('portail.dut.pdf_pending') }}</p>@endif
            @foreach ($blockers as $text)<p class="dc-blocked">{{ $text }}</p>@endforeach
        </div>

        <div class="dc-actions">
            @if ($can['can_edit'])
                <x-portail.pill :href="route('app.dut.review', $dut)" icon="arrow">{{ __('portail.dut.actions.'.($can['can_issue'] ? 'review' : 'check')) }}</x-portail.pill>
                <x-portail.pill variant="line" :href="route('app.dut.edit', $dut)">{{ __('portail.dut.actions.edit') }}</x-portail.pill>
            @endif
            @if ($pdfReady)
                <x-portail.pill :href="$screen->pdfUrl($dut)" icon="download">{{ __('portail.dut.actions.download') }}</x-portail.pill>
            @endif
            @foreach (['depart' => $can['can_depart'], 'deliver' => $can['can_deliver']] as $action => $isAllowed)
                @if ($isAllowed)
                    {{-- Confirmation sans JavaScript. --}}
                    <details class="du-confirm">
                        <summary class="ep-pill ep-pill--blue">{{ __('portail.dut.actions.'.$action) }}</summary>
                        <form method="post" action="{{ route('app.dut.'.$action, $dut) }}" data-once>
                            @csrf
                            <p class="ep-sm">{{ __('portail.dut.confirm.'.$action) }}</p>
                            <x-portail.pill type="submit" icon="arrow">{{ __('portail.dut.actions.confirm_'.$action) }}</x-portail.pill>
                        </form>
                    </details>
                @endif
            @endforeach
            @if ($status === DutStatus::Cancelled)
                @can('draft', $dut->organization)
                    @if ($dut->organization->is(auth()->user()->currentOrganization()))<x-portail.pill variant="line" :href="route('app.dut.create')" icon="plus">{{ __('portail.app.new_dut') }}</x-portail.pill>@endif
                @endcan
            @endif
        </div>
    </section>

    <div class="dc-columns">
        <div class="dc-main dc-stack">
            @foreach (array_keys(DutScreen::SECTIONS) as $section)
                <section class="ep-card" aria-labelledby="infos-{{ $section }}">
                    <h2 class="ep-h3" id="infos-{{ $section }}">{{ __('portail.dut.sections.'.$section) }}</h2>
                    @include('portail.app.documents.bsc-details', ['details' => $screen->details($dut, $section), 'todo' => $can['can_edit']])
                    @if ($section === 'goods' && $dut->bscRequest)
                        <a href="{{ route('app.bsc.show', $dut->bscRequest) }}" class="ep-go">{{ __('portail.actions.view') }} {{ $dut->bscRequest->reference }}</a>
                    @endif
                </section>
            @endforeach
        </div>

        <div class="dc-aside">
            @if ($qrCode)
                <section class="ep-card" aria-labelledby="qr">
                    <h2 class="ep-h4" id="qr">{{ __('portail.dut.qr.title') }}</h2>
                    <img src="{{ $qrCode }}" width="200" height="200" alt="{{ __('portail.dut.qr.alt', ['reference' => $dut->reference]) }}" class="du-qr">
                    <p class="ep-sm">{{ __('portail.dut.qr.'.($status === DutStatus::Delivered ? 'done' : 'text')) }}</p>
                    <a href="{{ route('verify.dut', $dut->qr_token) }}" class="ep-go">{{ __('portail.dut.qr.open') }}</a>
                </section>
            @endif

            @if ($follow || $dut->convoy)
                <section class="ep-card" aria-labelledby="suivi">
                    <h2 class="ep-h4" id="suivi">{{ __('portail.dut.follow.title') }}</h2>
                    <dl class="dc-dl">
                        @foreach ($follow as $key => $date)<dt>{{ __('portail.dut.follow.'.$key) }}</dt><dd>{{ BscScreen::moment($date) }}</dd>@endforeach
                        @if ($dut->convoy)<dt>{{ __('portail.dut.follow.convoy') }}</dt><dd>{{ $dut->convoy->reference }} · {{ $dut->convoy->status->label() }}</dd>@endif
                    </dl>
                </section>
            @endif

            <section class="ep-card" aria-labelledby="historique">
                <h2 class="ep-h4" id="historique">{{ __('portail.bsc.history.title') }}</h2>
                <ol class="dc-history">
                    @foreach (FileHistory::of($dut, __('portail.dut.created')) as $event)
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
                    <summary>{{ __('portail.dut.actions.cancel') }}</summary>
                    <form method="post" action="{{ route('app.dut.cancel', $dut) }}" data-once>
                        @csrf
                        <p class="ep-sm">{{ __('portail.dut.confirm.'.($isDraft ? 'cancel_draft' : 'cancel_issued')) }}</p>
                        <x-portail.pill variant="line" type="submit" small>{{ __('portail.dut.actions.confirm_cancel') }}</x-portail.pill>
                    </form>
                </details>
            @endif

            <div class="ep-dark">
                <h2 class="ep-num-label">{{ __('portail.nav.help') }}</h2>
                <p class="ep-sm">{{ __('portail.dut.help_text') }}</p>
                <a href="{{ route('services.show', 'dut') }}" class="ep-go">{{ __('portail.dut.sheet') }}</a>
                <a href="{{ route('help') }}" class="ep-go">{{ __('portail.help.contact') }}</a>
            </div>
        </div>
    </div>
@endsection

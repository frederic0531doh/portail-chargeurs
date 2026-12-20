{{-- Récapitulatif d'un brouillon avant l'émission, qui est définitive. Sans source dans la maquette : mêmes éléments que le BSC. --}}
@php
    use App\Http\Controllers\Portail\Support\BscScreen;
    use App\Http\Controllers\Portail\Support\DutScreen;

    $isReady = ! $missing && ! $unusableBsc;
@endphp
@extends('layouts.portail-app', ['active' => 'dut', 'title' => $dut->reference.', '.__('portail.dut.review.title')])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.footer.online')" :title="__('portail.app.documents')">@include('portail.app.documents.tabs', ['doc' => 'dut'])</x-portail.page-title>
    <x-portail.other-organization :file="$dut" />

    <section class="ep-card du-card" aria-labelledby="titre-dut">
        <div class="dc-head">
            <h2 class="ep-h3" id="titre-dut">{{ __('portail.dut.review.title') }} · {{ $dut->reference }}</h2>
            <span class="st st--draft">{{ BscScreen::saved($dut) }}</span>
        </div>

        @if ($errors->any())
            <div class="flash flash--error" role="alert"><ul class="dc-errors">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
        @endif
        @if ($missing)
            <div class="db-notice">
                <h3 class="ep-h4">{{ __('portail.dut.review.missing') }}</h3>
                <ul>@foreach ($missing as $label)<li>{{ $label }}</li>@endforeach</ul>
            </div>
        @endif
        @if ($unusableBsc)
            <div class="db-notice"><p>{{ __('portail.dut.review.bsc', ['reference' => $dut->bscRequest?->reference]) }}</p></div>
        @endif
        @if ($isReady)<p class="ep-txt">{{ __('portail.dut.review.complete') }}</p>@endif

        @foreach (array_keys(DutScreen::SECTIONS) as $section)
            <div class="dc-block">
                <h3 class="ep-label">{{ __('portail.dut.sections.'.$section) }}</h3>
                @include('portail.app.documents.bsc-details', ['details' => $screen->details($dut, $section), 'todo' => true])
            </div>
        @endforeach

        @if ($blockers)
            <div class="db-notice">@foreach ($blockers as $text)<p>{{ $text }}</p>@endforeach @unless ($dut->organization->isVerified())<p><a href="{{ route('app.organization') }}#statut">{{ __('portail.organization.open') }}</a></p>@endunless</div>
        @elseif ($isReady)
            <div class="db-notice" id="definitif">
                <h3 class="ep-h4">{{ __('portail.dut.review.final_title') }}</h3>
                <p>{{ __('portail.dut.review.final_text') }}</p>
            </div>
        @endif

        <div class="dc-nav">
            <x-portail.pill variant="line" :href="route('app.dut.edit', $dut)">{{ __('portail.dut.actions.edit') }}</x-portail.pill>
            @if ($isReady && $can['can_issue'])
                <form method="post" action="{{ route('app.dut.issue', $dut) }}" data-once>@csrf<x-portail.pill type="submit" icon="arrow" aria-describedby="definitif">{{ __('portail.dut.actions.confirm_issue') }}</x-portail.pill></form>
            @else
                <x-portail.pill variant="line" :href="route('app.dut.show', $dut)">{{ __('portail.bsc.actions.open') }}</x-portail.pill>
            @endif
        </div>
    </section>
@endsection

{{--
    Page ouverte par le QR code d'un DUT, sur un téléphone, au bord d'une route : la réponse d'abord, sans menu. `dut` :
    champs publics de DutVerification, les seuls à montrer ; null si le code est inconnu.
--}}
@php
    use App\Http\Controllers\Portail\Support\BscScreen;
    use App\Http\Controllers\Portail\Support\DutScreen;

    $verdict = $dut === null ? 'unknown' : ($dut['is_valid'] ? 'valid' : 'invalid');
    $rows = $dut === null ? [] : [
        __('portail.dut.fields.tractor_plate') => $dut['tractor_plate'],
        __('portail.dut.fields.trailer_plate') => $dut['trailer_plate'],
        __('portail.dut.fields.carrier_name') => $dut['carrier_name'],
        __('portail.dut.fields.origin') => $dut['origin'],
        __('portail.dut.fields.destination') => $dut['destination'],
        __('portail.verify.departure') => DutScreen::departure($dut['departure_at']),
        __('portail.dut.follow.issued') => $dut['issued_at'] ? BscScreen::moment($dut['issued_at']) : null,
        __('portail.table.status') => $dut['status']->label(),
    ];
@endphp
@extends('layouts.portail-base', ['title' => __('portail.verify.'.$verdict).', '.__('portail.verify.dut')])

@push('styles')<meta name="robots" content="noindex, nofollow">@endpush

@section('body')
    <div class="vd">
        <header class="pt-bar vd-bar">
            <a href="{{ route('home') }}" class="pt-brand" aria-label="{{ __('portail.home_label') }}">
                <img src="{{ asset('images/portail/logo-oic-blanc.png') }}" alt="{{ __('portail.oic') }}">
                <span class="sep" aria-hidden="true"></span>
                <span class="nm"><b>{{ __('portail.name') }}</b><span>{{ __('portail.verify.dut') }}</span></span>
            </a>
            <x-portail.lang-switch />
        </header>
        <main id="contenu" tabindex="-1" class="vd-card">
            <div class="vd-verdict vd-verdict--{{ $verdict }}">
                <span class="vd-ic"><x-portail.icon :name="$verdict === 'valid' ? 'check' : 'cross'" size="34" stroke="3" /></span>
                <div>
                    <h1>{{ __('portail.verify.'.$verdict) }}</h1>
                    <p>{{ $dut === null ? __('portail.verify.unknown_text') : __('portail.verify.states.'.$dut['status']->value) }}</p>
                </div>
            </div>
            <div class="vd-body">
                @if ($dut === null)
                    <ul class="dc-list">@foreach (__('portail.verify.unknown_steps') as $text)<li>{{ $text }}</li>@endforeach</ul>
                    <x-portail.pill :href="route('help')" variant="line">{{ __('portail.help.contact') }}</x-portail.pill>
                @else
                    <div>
                        <p class="ep-label">{{ __('portail.verify.name') }}</p>
                        <h2 class="ep-h3">{{ $dut['reference'] }}</h2>
                    </div>
                    <p class="vd-compare">{{ __('portail.verify.compare') }}</p>
                    <dl class="vd-dl">
                        @foreach ($rows as $label => $value)
                            <div><dt>{{ $label }}</dt><dd @class(['vd-none' => blank($value)])>{{ filled($value) ? $value : __('portail.bsc.empty_value') }}</dd></div>
                        @endforeach
                    </dl>
                    <p class="ep-xs">{{ __('portail.verify.checked', ['date' => BscScreen::moment(now())]) }}</p>
                    <a href="{{ route('help') }}" class="ep-go">{{ __('portail.help.contact') }}</a>
                @endif
            </div>
        </main>
    </div>
@endsection

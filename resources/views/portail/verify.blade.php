{{--
    Page ouverte par le QR code d'une carte du chargeur : la réponse d'abord, sans menu, comme celle du DUT. `card` :
    champs publics de CardVerification, les seuls à montrer (jamais de personne, de coordonnées, de NCC, de montant ni
    de motif de suspension) ; null si le code est inconnu.
--}}
@php
    use App\Http\Controllers\Portail\Support\BscScreen;
    use App\Support\DisplayDate;

    $verdict = $card === null ? 'unknown' : ($card['is_valid'] ? 'valid' : 'invalid');
    // Carte encore « en cours » mais échéance passée (commande d'échéance pas encore passée) : on le dit.
    $state = $card === null ? null : ($card['status']->isCurrent() && ! $card['is_valid'] ? 'past' : $card['status']->value);
    $rows = $card === null ? [] : [
        __('portail.verify.card_check.organization') => $card['organization_name'],
        __('portail.verify.card_check.issued') => DisplayDate::format($card['issued_at']),
        __('portail.verify.card_check.expires') => DisplayDate::format($card['expires_at']),
        __('portail.table.status') => $card['status']->label(),
    ];
@endphp
@extends('layouts.portail-base', ['title' => __('portail.verify.card_check.'.$verdict).', '.__('portail.verify.card')])

@push('styles')<meta name="robots" content="noindex, nofollow">@endpush

@section('body')
    <div class="vd">
        <header class="pt-bar vd-bar">
            <a href="{{ route('home') }}" class="pt-brand" aria-label="{{ __('portail.home_label') }}">
                <img src="{{ asset('images/portail/logo-oic-blanc.png') }}" alt="{{ __('portail.oic') }}">
                <span class="sep" aria-hidden="true"></span>
                <span class="nm"><b>{{ __('portail.name') }}</b><span>{{ __('portail.verify.card') }}</span></span>
            </a>
            <x-portail.lang-switch />
        </header>
        <main id="contenu" tabindex="-1" class="vd-card">
            <div class="vd-verdict vd-verdict--{{ $verdict }}">
                <span class="vd-ic"><x-portail.icon :name="$verdict === 'valid' ? 'check' : 'cross'" size="34" stroke="3" /></span>
                <div>
                    <h1>{{ __('portail.verify.card_check.'.$verdict) }}</h1>
                    <p>{{ $card === null ? __('portail.verify.card_check.unknown_text') : __('portail.verify.card_check.states.'.$state) }}</p>
                </div>
            </div>
            <div class="vd-body">
                @if ($card === null)
                    <ul class="dc-list">@foreach (__('portail.verify.card_check.unknown_steps') as $text)<li>{{ $text }}</li>@endforeach</ul>
                    <x-portail.pill :href="route('help')" variant="line">{{ __('portail.help.contact') }}</x-portail.pill>
                @else
                    <div>
                        <p class="ep-label">{{ __('portail.verify.card_check.name') }}</p>
                        <h2 class="ep-h3">{{ filled($card['number']) ? __('portail.card.visual.number', ['number' => $card['number']]) : __('portail.bsc.empty_value') }}</h2>
                    </div>
                    <p class="vd-compare">{{ __('portail.verify.card_check.compare') }}</p>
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

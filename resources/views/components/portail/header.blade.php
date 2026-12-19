{{-- PortalHeader.dc.html. `active` : Accueil, Services, Procédures, Aide. --}}
@props(['active' => null])
@php
    $items = [
        'Accueil' => [__('portail.nav.home'), route('home')],
        'Services' => [__('portail.nav.services'), route('home').'/#services'],
        'Procédures' => [__('portail.nav.procedures'), $published->contains('slug', 'bsc') ? route('services.show', 'bsc') : route('home').'/#services'],
        'Aide' => [__('portail.nav.help'), route('home').'/#aide'],
    ];
@endphp
<header class="pt-header">
    <div class="pt-bar mx-glass">
        <a href="{{ route('home') }}" class="pt-brand" aria-label="{{ __('portail.home_label') }}">
            <img src="{{ asset('images/portail/logo-oic-blanc.png') }}" alt="{{ __('portail.oic') }}">
            <span class="sep" aria-hidden="true"></span>
            <span class="nm"><b>{{ __('portail.name') }}</b><span>{{ __('portail.tagline') }}</span></span>
        </a>
        <nav class="pt-nav" aria-label="{{ __('portail.nav.label') }}">
            @foreach ($items as $key => [$label, $href])
                <a href="{{ $href }}" @class(['on' => $key === $active]) @if ($key === $active) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="pt-actions">
            <x-portail.lang-switch />
            @if ($spaceUrl)
                <x-portail.pill :href="$spaceUrl" icon="login">{{ __('portail.actions.my_space') }}</x-portail.pill>
            @else
                <x-portail.pill :href="route('register')" variant="ghost">{{ __('portail.actions.register') }}</x-portail.pill>
                <x-portail.pill :href="route('login')" icon="login">{{ __('portail.actions.login') }}</x-portail.pill>
            @endif
        </div>
    </div>
</header>

{{--
    Habillage des pages d'accès (Invite-Connexion.dc.html). Styles : resources/css/portail/pages/acces.css.
    `title`, `text` : titre et introduction. `languageSwitch` : faux quand la page répond à un envoi (aucune page GET à cette adresse).
--}}
@extends('layouts.portail-base')

@section('body')
    <div class="ac">
        <div aria-hidden="true" class="ac-glow"></div>
        <svg aria-hidden="true" viewBox="0 0 1440 1100" preserveAspectRatio="none" class="ac-routes">
            <path class="mx-route" d="M-40 900 C 300 820, 520 960, 820 820 S 1260 640, 1500 680" fill="none" stroke="#F27E2F" stroke-width="2"></path>
            <path class="mx-route slow" d="M-40 980 C 380 930, 640 1010, 980 910 S 1300 840, 1500 870" fill="none" stroke="#BDC8DC" stroke-width="1.5"></path>
        </svg>
        <header class="pt-bar ac-bar">
            <a href="{{ route('home') }}" class="pt-brand" aria-label="{{ __('portail.home_label') }}">
                <img src="{{ asset('images/portail/logo-oic-blanc.png') }}" alt="{{ __('portail.oic') }}">
                <span class="sep" aria-hidden="true"></span>
                <span class="nm"><b>{{ __('portail.name') }}</b><span>{{ __('portail.tagline') }}</span></span>
            </a>
            <div class="pt-actions">
                @if ($languageSwitch ?? true)<x-portail.lang-switch />@endif
                <x-portail.pill :href="route('home')" variant="ghost">{{ auth()->check() ? __('portail.nav.home') : __('portail.actions.guest') }}</x-portail.pill>
            </div>
        </header>

        <div class="ep-wrap ac-cols">
            <div class="ac-side">
                <img src="{{ asset('images/portail/corridor-camion.jpg') }}" alt="{{ __('portail.auth.side.image') }}" class="ac-side-img">
                <div aria-hidden="true" class="ac-side-veil"></div>
                <span class="ac-badge"><span class="mx-pulse"></span><span class="mx-eyebrow">{{ __('portail.sidebar.label') }}</span></span>
                <p class="ac-claim">{{ __('portail.auth.side.title') }} <span>{{ __('portail.auth.side.accent') }}</span></p>
                <div class="ac-points">
                    @foreach (__('portail.auth.side.points') as $point)
                        <span><span class="mx-glass">{{ $point['label'] }}</span>{{ $point['text'] }}</span>
                    @endforeach
                </div>
            </div>

            <main id="contenu" tabindex="-1" class="ac-card">
                <x-portail.flash />
                @yield('tabs')
                <div class="ac-form">
                    <div class="ac-head">
                        <h1 class="ep-h2">{{ $title }}</h1>
                        <p class="ep-sm">{{ $text }}</p>
                    </div>
                    @yield('form')
                </div>
            </main>
        </div>
    </div>
@endsection

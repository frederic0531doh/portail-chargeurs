{{--
    Pages 403, 404 et 419 du portail. Aucune lecture en base et aucune session exigée : ni en-tête, ni pied de page,
    ni utilisateur chargé. Le message technique de l'exception n'est jamais affiché ; celui d'une erreur métier
    (PortailException), écrit pour l'utilisateur, l'est.
--}}
@php
    $status = $exception->getStatusCode();
    $business = $exception instanceof \App\Exceptions\PortailException;
    // Page précédente : seulement sur ce site, et jamais la page en erreur elle-même.
    $site = request()->attributes->get('portail.root', request()->root());
    $referer = (string) request()->headers->get('referer');
    $sameSite = $referer === $site || str_starts_with($referer, $site.'/');
    $previous = $sameSite && ! (request()->isMethod('GET') && $referer === request()->fullUrl()) ? $referer : null;
    // Identifiant gardé en session, sans charger le compte. /connexion mène ensuite chacun à son espace.
    $signedIn = request()->hasSession() && request()->session()->has(auth()->guard('web')->getName());
    $noSpace = $business && $exception->errorCode === 'auth.organization_required';
    $retry = $status === 419 && $previous;
@endphp
@extends('layouts.portail-base', ['title' => __("portail.errors.{$status}.title")])

@section('body')
    <div class="ac er">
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
            {{-- Après un envoi, aucune page ne répond à cette adresse dans l'autre langue. --}}
            @if (request()->isMethod('GET'))<div class="pt-actions"><x-portail.lang-switch /></div>@endif
        </header>
        <div class="ep-wrap er-main">
            <main id="contenu" tabindex="-1" class="ac-card er-card">
                <span class="ep-big" aria-hidden="true">{{ $status }}</span>
                <div class="ac-head">
                    <h1 class="ep-h2">{{ __("portail.errors.{$status}.title") }}</h1>
                    <p class="ep-txt">{{ $business ? $exception->getMessage() : __("portail.errors.{$status}.text") }}</p>
                </div>
                <div class="er-actions">
                    @if ($retry)
                        <x-portail.pill :href="$previous" icon="arrow">{{ __('portail.errors.retry') }}</x-portail.pill>
                        <x-portail.pill :href="route('home')" variant="line">{{ __('portail.nav.home') }}</x-portail.pill>
                    @else
                        <x-portail.pill :href="route('home')" icon="arrow">{{ __('portail.nav.home') }}</x-portail.pill>
                        @if ($previous)<x-portail.pill :href="$previous" variant="line">{{ __('portail.errors.previous') }}</x-portail.pill>@endif
                    @endif
                </div>
                <ul class="er-links">
                    @unless ($noSpace)<li><a href="{{ route('login') }}">{{ __($signedIn ? 'portail.errors.space' : 'portail.actions.login') }}</a></li>@endunless
                    <li><a href="{{ route('home') }}/#services">{{ __('portail.errors.services') }}</a></li>
                    <li><a href="{{ route('home') }}/#aide">{{ __('portail.actions.contact') }}</a></li>
                </ul>
            </main>
        </div>
    </div>
@endsection

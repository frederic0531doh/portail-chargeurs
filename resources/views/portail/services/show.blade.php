{{-- PROVISOIRE : fiche à intégrer d'après Invite-Service.dc.html (/portail-page "Fiche service"). --}}
@extends('layouts.portail-public', ['active' => 'Services', 'title' => $service['title_fr']])

@section('content')
    <section class="pagehead">
        <div class="ep-wrap" style="padding-top: 48px; padding-bottom: 72px; display: flex; flex-direction: column; gap: 18px">
            <nav aria-label="{{ __('portail.service.breadcrumb') }}" class="ep-chips">
                <a href="{{ route('home') }}" class="ep-chip" style="color: #061A33; text-decoration: none">{{ __('portail.nav.home') }}</a>
                <a href="{{ route('home') }}/#services" class="ep-chip" style="color: #061A33; text-decoration: none">{{ __('portail.nav.services') }}</a>
                <span class="ep-chip" aria-current="page">{{ $service['code'] }}</span>
            </nav>
            <h1 class="ep-h2" style="color: #FFFFFF" lang="fr">{{ $service['title_fr'] }}</h1>
            <p class="ep-lead" style="color: #D5DEEA; max-width: 62ch" lang="fr">{{ $service['summary_fr'] }}</p>
            <div class="ep-chips"><span class="ep-chip">{{ __('portail.service.delay') }}</span><span class="ep-chip">{{ __('portail.service.cost') }}</span></div>
        </div>
    </section>
    <section class="ep-sec">
        <div class="ep-wrap ep-split">
            <div class="main"><x-portail.draft-notice /></div>
            <aside class="side ep-dark">
                <span class="ep-num-label">{{ __($service['requires_account'] ? 'portail.service.account_required' : 'portail.service.free_access') }}</span>
                <p class="ep-sm" lang="fr">{{ $service['access_note_fr'] }}</p>
                @guest
                    <x-portail.pill :href="route('login')" icon="arrow" style="justify-content: center">{{ __('portail.actions.login') }}</x-portail.pill>
                    <x-portail.pill :href="route('register')" variant="ghost" style="justify-content: center">{{ __('portail.actions.register_shipper') }}</x-portail.pill>
                @else
                    <x-portail.pill :href="route('app.dashboard')" icon="arrow" style="justify-content: center">{{ __('portail.actions.my_space') }}</x-portail.pill>
                @endguest
            </aside>
        </div>
    </section>
@endsection

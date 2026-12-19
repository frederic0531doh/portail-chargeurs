{{-- PROVISOIRE : habillage à intégrer d'après Invite-Connexion.dc.html (/portail-page Connexion). --}}
@extends('layouts.portail-public')

@section('content')
    <section class="ep-sec">
        <div class="ep-wrap" style="max-width: 760px">
            <div class="ep-card" style="padding: 44px; gap: 24px">
                @yield('tabs')
                <div style="display: flex; flex-direction: column; gap: 8px">
                    <h1 class="ep-h2" style="font-size: 40px; line-height: 46px">{{ $title }}</h1>
                    <p class="ep-sm">{{ $text }}</p>
                </div>
                <x-portail.draft-notice>{{ __('portail.auth.closed') }}</x-portail.draft-notice>
                @yield('form')
            </div>
        </div>
    </section>
@endsection

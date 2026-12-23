{{-- Lien de suivi d'un ticket invité expiré ou altéré (403, rendu dans bootstrap/app.php) : comment obtenir un nouveau lien. --}}
@extends('layouts.portail-public', ['active' => 'Aide', 'title' => __('portail.help.expired.title')])

@push('styles')<meta name="robots" content="noindex, nofollow">@endpush

@section('content')
    <section class="ep-sec hp-ticket">
        <div class="ep-wrap tk-guest">
            <div class="ep-card tk-expired">
                <span class="pt-ic" aria-hidden="true"><x-portail.icon name="lock" /></span>
                <span class="mx-eyebrow">{{ __('portail.help.eyebrow') }}</span>
                <h1 class="ep-h2">{{ __('portail.help.expired.title') }}</h1>
                <p class="ep-txt">{{ __('portail.help.expired.text') }}</p>
                <ul class="dc-list">@foreach (__('portail.help.expired.steps', ['days' => $days]) as $step)<li>{{ $step }}</li>@endforeach</ul>
                <x-portail.pill :href="route('help').'#ticket'" icon="arrow">{{ __('portail.help.expired.action') }}</x-portail.pill>
                <p class="ep-sm"><x-portail.contact-link type="phone" :value="$contact['phone'] ?? null" /> · <x-portail.contact-link type="email" :value="$contact['email'] ?? null" /></p>
            </div>
        </div>
    </section>
@endsection

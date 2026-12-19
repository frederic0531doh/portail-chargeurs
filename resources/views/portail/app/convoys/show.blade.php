{{-- PROVISOIRE : suivi d'un convoi, à intégrer d'après App-Geolocalisation.dc.html. --}}
@extends('layouts.portail-app', ['active' => 'geo', 'title' => $convoy['reference']])

@section('content')
    <x-portail.page-title demo :eyebrow="__('portail.services.geo_long')" :title="$convoy['reference']">
        <x-portail.status-badge :label="$convoy['label']" :color="$convoy['color']" lang="fr" />
    </x-portail.page-title>
    <x-portail.draft-notice />
    <div class="ep-card">
        <p class="ep-h4">{{ $convoy['route'] }} · {{ __('portail.app.trucks', ['count' => $convoy['trucks']]) }}</p>
        <p class="ep-sm">{{ __('portail.app.eta') }} : <span lang="fr">{{ $convoy['eta'] }}</span></p>
        <span class="bar"><i style="width: {{ $convoy['progress'] }}%"></i></span>
        <x-portail.pill :href="route('app.convoys.index')" variant="line" style="align-self: flex-start">{{ __('portail.actions.back') }}</x-portail.pill>
    </div>
@endsection

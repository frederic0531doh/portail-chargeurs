{{-- PROVISOIRE : carte et suivi à intégrer d'après App-Geolocalisation.dc.html (/portail-page Convois). --}}
@extends('layouts.portail-app', ['active' => 'geo', 'title' => __('portail.services.geo_long')])

@section('content')
    <x-portail.page-title demo :eyebrow="__('portail.footer.online')" :title="__('portail.services.geo_long')" />
    <x-portail.draft-notice />
    <h2 class="ep-h3">{{ __('portail.app.convoys') }} ({{ count($convoys) }})</h2>
    <div class="ep-grid ep-g3">
        @foreach ($convoys as $convoy)
            <a href="{{ route('app.convoys.show', $convoy['uuid']) }}" class="ep-card" style="padding: 24px">
                <span style="display: flex; justify-content: space-between; align-items: center"><span class="ep-h4">{{ $convoy['reference'] }}</span><x-portail.status-badge :label="$convoy['label']" :color="$convoy['color']" lang="fr" /></span>
                <span class="ep-sm">{{ $convoy['route'] }} · {{ __('portail.app.trucks', ['count' => $convoy['trucks']]) }}</span>
                <span class="bar"><i style="width: {{ $convoy['progress'] }}%"></i></span>
            </a>
        @endforeach
    </div>
@endsection

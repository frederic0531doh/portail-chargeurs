{{--
    Suivi partagé d'un convoi (/suivi/{token}), ouvert par un tiers sans compte, souvent sur un téléphone. `convoy` :
    tableau de ConvoyShareLink::find(), seules informations à montrer (jamais d'immatriculation, de structure, de DUT ni de
    chauffeur) ; null si le lien est invalide, expiré ou le convoi annulé. Mise en page de la vérification d'un DUT.
--}}
@php
    use App\Http\Controllers\Portail\Support\BscScreen;
    use App\Http\Controllers\Portail\Support\ConvoyScreen;

    $positions = $convoy === null ? [] : array_values(array_map(
        fn (array $position, int $i) => ['number' => $i + 1, ...ConvoyScreen::point($position['lat'], $position['lng'], $position['recorded_at'])],
        $convoy['positions'], array_keys($convoy['positions']),
    ));
    $rows = $convoy === null ? [] : [
        __('portail.table.status') => $convoy['status']->label(),
        __('portail.table.route') => $convoy['origin'].' → '.$convoy['destination'],
        __('portail.track.trucks') => (string) $convoy['vehicles_count'],
        __('portail.track.departed') => $convoy['departed_at'] ? BscScreen::moment($convoy['departed_at']) : __('portail.convoys.point.not_departed'),
        __('portail.convoys.fields.eta') => match (true) {
            $convoy['arrived_at'] !== null => __('portail.convoys.eta.arrived', ['date' => BscScreen::moment($convoy['arrived_at'])]),
            $convoy['eta'] !== null => __('portail.convoys.eta.expected', ['date' => BscScreen::moment($convoy['eta'])]),
            default => __('portail.convoys.eta.none'),
        },
        __('portail.track.last_position') => $convoy['last_position_at'] ? BscScreen::moment($convoy['last_position_at']) : null,
    ];
    $config = [
        'mode' => 'public',
        'url' => null,
        'selected' => null,
        'convoys' => [],
        'points' => array_map(fn (array $p) => ['lat' => $p['lat'], 'lng' => $p['lng'], 'label' => __('portail.track.vehicle', ['number' => $p['number']])], $positions),
        'labels' => [],
    ];
    $title = $convoy === null ? __('portail.track.unknown') : __('portail.track.title').' '.$convoy['reference'];
@endphp
@extends('layouts.portail-base', ['title' => $title])

@push('styles')<meta name="robots" content="noindex, nofollow">@endpush

@section('body')
    <div class="vd">
        <header class="pt-bar vd-bar">
            <a href="{{ route('home') }}" class="pt-brand" aria-label="{{ __('portail.home_label') }}">
                <img src="{{ asset('images/portail/logo-oic-blanc.png') }}" alt="{{ __('portail.oic') }}">
                <span class="sep" aria-hidden="true"></span>
                <span class="nm"><b>{{ __('portail.name') }}</b><span>{{ __('portail.track.title') }}</span></span>
            </a>
            <x-portail.lang-switch />
        </header>
        <main id="contenu" tabindex="-1" class="vd-card">
            @if ($convoy === null)
                <div class="vd-verdict vd-verdict--unknown">
                    <span class="vd-ic"><x-portail.icon name="cross" size="34" stroke="3" /></span>
                    <div>
                        <h1>{{ __('portail.track.unknown') }}</h1>
                        <p>{{ __('portail.track.unknown_text') }}</p>
                    </div>
                </div>
                <div class="vd-body">
                    <x-portail.pill :href="route('help')" variant="line">{{ __('portail.help.contact') }}</x-portail.pill>
                </div>
            @else
                <div class="tk-head">
                    <span class="mx-eyebrow">{{ __('portail.track.title') }}</span>
                    <h1>{{ $convoy['reference'] }}</h1>
                    <x-portail.status-badge :status="$convoy['status']" />
                </div>
                <div class="vd-body" x-data="portailConvoyMap(@js($config))">
                    <dl class="vd-dl">
                        @foreach ($rows as $label => $value)
                            <div><dt>{{ $label }}</dt><dd @class(['vd-none' => blank($value)])>{{ filled($value) ? $value : __('portail.bsc.empty_value') }}</dd></div>
                        @endforeach
                    </dl>

                    <h2 class="ep-h4">{{ __('portail.track.positions') }}</h2>
                    @if ($positions === [])
                        <p class="ep-sm">{{ __('portail.track.no_positions') }}</p>
                    @else
                        <div class="gv-map tk-map">
                            <div class="gv-canvas" x-ref="map" role="region" aria-label="{{ __('portail.convoys.map.label') }}"></div>
                            <p class="gv-map-msg" hidden :hidden="!mapFailed">{{ __('portail.convoys.map.unavailable') }}</p>
                        </div>
                        <ul class="gv-vehicles">
                            @foreach ($positions as $position)
                                <li><b>{{ __('portail.track.vehicle', ['number' => $position['number']]) }}</b><span class="ep-xs">{{ $position['coords'] }} · {{ $position['time'] }}</span></li>
                            @endforeach
                        </ul>
                    @endif

                    <p class="ep-xs">{{ __('portail.track.checked', ['date' => BscScreen::moment(now())]) }} {{ __('portail.track.expires', ['date' => BscScreen::moment($convoy['expires_at'])]) }}</p>
                    <x-portail.pill :href="request()->url()" variant="line" small>{{ __('portail.track.refresh') }}</x-portail.pill>
                </div>
            @endif
        </main>
    </div>
@endsection

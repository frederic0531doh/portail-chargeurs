{{--
    Panneau d'un convoi (App-Geolocalisation.dc.html, colonne de droite) : chiffres, points de passage, véhicules et
    dernières positions. La vitesse et les positions sont actualisées par portailConvoyMap (resources/js/portail.js) ;
    le texte rendu ici reste lisible sans JavaScript. `heading` : niveau du titre (h2 sur la carte, absent sur la fiche).
--}}
@php
    use App\Http\Controllers\Portail\Support\ConvoyScreen;

    $progress = $convoy->knownProgress();
    $duts = $screen->duts($convoy);
    $speed = $screen->lastSpeed($map);
@endphp
@isset($heading)
    <span class="gv-head"><h2 class="ep-h3" id="{{ $heading }}">{{ $convoy->reference }}</h2><x-portail.status-badge :status="$convoy->status" /></span>
    <span class="ep-sm">{{ ConvoyScreen::route($convoy) }}</span>
@endisset
@if ($progress !== null)
    <span class="bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress }}" aria-label="{{ __('portail.convoys.progress', ['percent' => $progress]) }}"><i style="width: {{ $progress }}%"></i></span>
@endif
<dl class="gv-dl">
    <dt>{{ __('portail.convoys.fields.trucks') }}</dt><dd>{{ $convoy->vehicles_count }}</dd>
    <dt>{{ __('portail.convoys.fields.escort') }}</dt><dd>{{ __('portail.convoys.escort.'.($convoy->escorted ? 'yes' : 'no')) }}</dd>
    <dt>{{ __('portail.convoys.fields.speed') }}</dt><dd x-text="speed(@js($convoy->uuid)) ?? '—'">{{ $speed ?? '—' }}</dd>
    <dt>{{ __('portail.convoys.fields.eta') }}</dt><dd>{{ ConvoyScreen::arrival($convoy) }}</dd>
    @if ($convoy->destinationCheckpoint)<dt>{{ __('portail.convoys.fields.zone') }}</dt><dd>{{ $convoy->destinationCheckpoint->name }}</dd>@endif
    <dt>{{ __('portail.convoys.fields.dut') }}</dt>
    <dd>
        @forelse ($duts as $dut)
            <a href="{{ route('app.dut.show', $dut) }}">{{ $dut->reference }}</a>@unless ($loop->last)<br>@endunless
        @empty
            {{ __('portail.convoys.none') }}
        @endforelse
    </dd>
</dl>

<span class="ep-label gv-sub">{{ __('portail.convoys.points') }}</span>
<ol class="gv-points">
    @foreach ($screen->points($convoy) as $point)
        <li @class(['done' => $point['done']])>
            <span class="gv-dot" aria-hidden="true"></span>
            <span><span class="gv-point-name">{{ $point['name'] }}</span>@if (filled($point['time']))<span class="ep-xs">{{ $point['time'] }}</span>@endif</span>
        </li>
    @endforeach
</ol>

<span class="ep-label gv-sub">{{ __('portail.convoys.vehicles') }}</span>
<ul class="gv-vehicles">
    @foreach ($map['vehicles'] as $vehicle)
        @php($line = $convoy->convoyVehicles->firstWhere('vehicle.uuid', $vehicle['uuid']))
        <li>
            <b>{{ $vehicle['plate'] }}</b>
            <span class="ep-xs" x-text="vehicleText(@js($convoy->uuid), @js($vehicle['uuid']))">{{ ConvoyScreen::vehicleText($vehicle) }}</span>
            @if ($line?->arrived_at)<span class="ep-xs">{{ __('portail.convoys.arrived_zone', ['date' => \App\Http\Controllers\Portail\Support\BscScreen::moment($line->arrived_at)]) }}</span>@endif
        </li>
    @endforeach
</ul>

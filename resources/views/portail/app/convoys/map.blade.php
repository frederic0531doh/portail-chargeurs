{{-- Carte Leaflet (portailConvoyMap). Les mêmes positions sont données en texte dans le panneau du convoi. --}}
<div class="gv-map">
    <div class="gv-canvas" x-ref="map" role="region" aria-label="{{ __('portail.convoys.map.label') }}"></div>
    <span class="gv-legend">{{ __('portail.convoys.map.legend') }}</span>
    <p class="gv-map-msg" hidden :hidden="!mapFailed">{{ __('portail.convoys.map.unavailable') }}</p>
</div>

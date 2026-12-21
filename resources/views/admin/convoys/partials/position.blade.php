{{-- Coordonnées d'un point GPS, avec un lien externe facultatif vers OpenStreetMap. `lat`, `lng` ; `at` : date du point. --}}
@php
    $latText = number_format((float) $lat, 5, '.', '');
    $lngText = number_format((float) $lng, 5, '.', '');
    $osm = 'https://www.openstreetmap.org/?mlat='.$latText.'&mlon='.$lngText.'#map=14/'.$latText.'/'.$lngText;
@endphp
<span class="tabular-nums whitespace-nowrap">{{ $latText }}, {{ $lngText }}</span>
@isset($at)
    <span class="block text-sm text-base-content/70 whitespace-nowrap">{{ \App\Support\DisplayDate::format($at, 'DD/MM/YYYY HH:mm') }}</span>
@endisset
<a class="link link-primary inline-flex items-center gap-1 text-sm whitespace-nowrap" href="{{ $osm }}" target="_blank" rel="noopener noreferrer">Voir sur OpenStreetMap (site externe)<x-admin.icon name="external" class="size-4" /><span class="sr-only">, nouvel onglet</span></a>

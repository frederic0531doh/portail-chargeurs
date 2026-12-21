{{-- Détails d'un événement du suivi : véhicule, lieu, durée de l'arrêt. `event`, `plates` (uuid => immatriculation). --}}
@php
    $data = $event->data ?? [];
    $plate = isset($data['vehicle']) ? ($plates[$data['vehicle']] ?? 'Véhicule retiré') : null;
@endphp
<ul class="text-sm text-base-content/80">
    @if ($plate)<li>Véhicule : {{ $plate }}</li>@endif
    @if ($event->checkpoint)<li>Lieu : {{ $event->checkpoint->name }} ({{ $event->checkpoint->kind->label() }})</li>@endif
    @if (isset($data['minutes']))<li>Arrêt de {{ number_format((int) $data['minutes'], 0, ',', "\u{202F}") }} min</li>@endif
    @if (isset($data['lat'], $data['lng']))<li>@include('admin.convoys.partials.position', ['lat' => $data['lat'], 'lng' => $data['lng']])</li>@endif
</ul>

{{-- Sous-menu du module Bourse de Fret. --}}
@php
    $tabs = array_filter([
        ['route' => 'admin.freight.index', 'active' => ['admin.freight.index', 'admin.freight.show'], 'label' => 'Offres de fret', 'allowed' => auth()->user()->can('viewAny', \App\Models\FreightOffer::class)],
        ['route' => 'admin.freight.capacities.index', 'active' => ['admin.freight.capacities.*'], 'label' => 'Camions disponibles', 'allowed' => auth()->user()->can('viewAny', \App\Models\FreightCapacity::class)],
        ['route' => 'admin.freight.statistics', 'active' => ['admin.freight.statistics'], 'label' => 'Statistiques', 'allowed' => auth()->user()->can('viewAny', \App\Models\FreightOffer::class)],
    ], fn (array $tab) => $tab['allowed']);
@endphp
<nav aria-label="Bourse de Fret" class="overflow-x-auto">
    <div class="tabs tabs-box min-w-max bg-base-100">
        @foreach ($tabs as $tab)
            @php($current = request()->routeIs(...$tab['active']))
            <a href="{{ route($tab['route']) }}" @class(['tab', 'tab-active font-semibold' => $current]) @if ($current) aria-current="page" @endif>{{ $tab['label'] }}</a>
        @endforeach
    </div>
</nav>

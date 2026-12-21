{{-- Sous-menu du module Convois. Le badge des alertes reprend celui du menu (App\Support\Admin\QueueCounts). --}}
@php
    $alertsCount = app(\App\Support\Admin\QueueCounts::class)->for(\App\Support\Admin\AdminModule::Convoys) ?? 0;
    $tabs = array_filter([
        ['route' => 'admin.convoys.index', 'active' => ['admin.convoys.index', 'admin.convoys.show'], 'label' => 'Suivi des convois', 'allowed' => auth()->user()->can('viewAny', \App\Models\Convoy::class)],
        ['route' => 'admin.convoys.alerts.index', 'active' => ['admin.convoys.alerts.*'], 'label' => 'Alertes', 'count' => $alertsCount, 'allowed' => true],
        ['route' => 'admin.convoys.vehicles.index', 'active' => ['admin.convoys.vehicles.*'], 'label' => 'Véhicules et boîtiers', 'allowed' => auth()->user()->can('viewAny', \App\Models\Vehicle::class)],
        ['route' => 'admin.convoys.checkpoints.index', 'active' => ['admin.convoys.checkpoints.*'], 'label' => 'Points de contrôle et zones', 'allowed' => true],
        ['route' => 'admin.convoys.telemetry.index', 'active' => ['admin.convoys.telemetry.*'], 'label' => 'Clients de télématique', 'allowed' => auth()->user()->can('viewAny', \App\Models\ApiClient::class)],
    ], fn (array $tab) => $tab['allowed']);
@endphp
<nav aria-label="Convois et géolocalisation" class="overflow-x-auto">
    <div class="tabs tabs-box min-w-max bg-base-100">
        @foreach ($tabs as $tab)
            @php($current = request()->routeIs(...$tab['active']))
            <a href="{{ route($tab['route']) }}" @class(['tab gap-2', 'tab-active font-semibold' => $current]) @if ($current) aria-current="page" @endif>
                {{ $tab['label'] }}
                @if ($tab['count'] ?? 0)
                    <span class="badge badge-sm badge-warning font-semibold tabular-nums">{{ $tab['count'] }}<span class="sr-only"> à traiter</span></span>
                @endif
            </a>
        @endforeach
    </div>
</nav>

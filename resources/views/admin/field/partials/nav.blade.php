{{-- Sous-menu d'un service de terrain. `type` : FieldRequestType. Le badge reprend celui du menu (App\Support\Admin\QueueCounts). --}}
@php
    use App\Enums\FieldRequestType;
    use App\Support\Admin\FieldQueue;

    $module = FieldQueue::module($type);
    $count = app(\App\Support\Admin\QueueCounts::class)->for($module) ?? 0;
    $tabs = [
        ['route' => $module->ability().'.index', 'active' => [$module->ability().'.index'], 'label' => 'Demandes', 'count' => $count],
        ...match ($type) {
            FieldRequestType::Parking => [['route' => 'admin.parking.sites.index', 'active' => ['admin.parking.sites.*'], 'label' => 'Parcs, entrées et sorties']],
            FieldRequestType::BondedWarehouse => [['route' => 'admin.warehouse.lots', 'active' => ['admin.warehouse.lots'], 'label' => 'Lots en entrepôt']],
            FieldRequestType::Escort => [['route' => 'admin.escort.planning', 'active' => ['admin.escort.planning'], 'label' => 'Planning des missions']],
            FieldRequestType::Transit => [],
        },
    ];
@endphp
@if (count($tabs) > 1)
    <nav aria-label="{{ $module->label() }}" class="overflow-x-auto">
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
@endif

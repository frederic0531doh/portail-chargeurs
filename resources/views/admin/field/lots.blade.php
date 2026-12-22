@extends('layouts.admin', ['title' => 'Lots en entrepôt', 'breadcrumbs' => [['label' => 'Entrepôt réel sous douane', 'url' => route('admin.warehouse.index')], ['label' => 'Lots en entrepôt']]])

@php
    use App\Enums\FieldRequestType;
    use App\Http\Controllers\Admin\WarehouseLotController;
    use App\Support\Admin\FieldQueue;
    use App\Support\DisplayDate;

    $tabs = [
        ['label' => 'En stock', 'count' => $counts['stock'], 'url' => route('admin.warehouse.lots'), 'current' => ! $released],
        ['label' => 'Sortis', 'count' => $counts['released'], 'url' => route('admin.warehouse.lots', ['etat' => WarehouseLotController::RELEASED]), 'current' => $released],
    ];
    $measure = fn ($lot, string $key, string $unit) => $lot->{$key} === null ? '—'
        : FieldQueue::measure($lot->releasedTotal($key), $unit).' sur '.FieldQueue::measure($lot->{$key}, $unit);
@endphp

@section('content')
    <x-admin.page-header eyebrow="Terrain" title="Lots en entrepôt réel sous douane" subtitle="Les plus anciens en tête. Capacité de l’entrepôt : [à fournir] par l’OIC." />

    @include('admin.field.partials.nav', ['type' => FieldRequestType::BondedWarehouse])

    <nav aria-label="Filtrer les lots" class="overflow-x-auto">
        <div class="tabs tabs-border min-w-max">
            @foreach ($tabs as $tab)
                <a href="{{ $tab['url'] }}" @class(['tab gap-2', 'tab-active font-semibold' => $tab['current'], 'text-base-content/80' => ! $tab['current']]) @if ($tab['current']) aria-current="page" @endif>
                    {{ $tab['label'] }} <span class="badge badge-sm tabular-nums">{{ $tab['count'] }}</span>
                </a>
            @endforeach
        </div>
    </nav>

    <x-admin.data-table id="lots" caption="Lots en entrepôt" :rows="$lots" :empty="$released ? 'Aucun lot sorti.' : 'Aucun lot en stock.'"
        :columns="['lot' => 'Lot', 'request' => 'Demande', 'organization' => 'Structure', 'entered' => 'Entré le', 'weight' => 'Poids sorti', 'volume' => 'Volume sorti', 'batches' => 'Sorties']">
        @foreach ($lots as $lot)
            <tr>
                <th scope="row" class="min-w-40 break-words">{{ $lot->description }}</th>
                <td class="whitespace-nowrap"><x-admin.record-link :record="$lot->fieldRequest" /></td>
                <td class="min-w-40 break-words">{{ $lot->fieldRequest->organization->legal_name }}</td>
                <td class="whitespace-nowrap">{{ DisplayDate::format($lot->entered_at, 'DD/MM/YYYY') }}<span class="block text-sm text-base-content/70">depuis <x-admin.age-badge :since="$lot->entered_at" /></span></td>
                <td class="whitespace-nowrap tabular-nums">{{ $measure($lot, 'weight_t', 't') }}</td>
                <td class="whitespace-nowrap tabular-nums">{{ $measure($lot, 'volume_m3', 'm³') }}</td>
                <td class="whitespace-nowrap">{{ count($lot->release_batches ?? []) }}@if ($lot->released_at)<span class="block text-sm text-base-content/70">sorti le {{ DisplayDate::format($lot->released_at, 'DD/MM/YYYY') }}</span>@endif</td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection

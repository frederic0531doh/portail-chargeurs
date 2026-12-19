{{--
    Liste d'une file d'attente.
    - columns : clé => libellé, ou clé => ['label' => …, 'sortable' => true, 'class' => …]
    - rows : pagination ou collection ; sort : App\Support\Admin\TableSort
    - slot par défaut : les <tr> ; slot `filters` : champs du formulaire GET ; slot `bulk` : boutons d'actions groupées
    - sélection : `bulk-action` (URL d'envoi) et, dans chaque ligne, <x-admin.row-select :value="$record->uuid" />
--}}
@props(['columns', 'rows', 'caption', 'sort' => null, 'search' => null, 'searchParam' => 'q', 'bulkAction' => null, 'empty' => 'Aucun dossier à afficher.'])
@php
    $tableId = $attributes->get('id', 'file');
    $paginated = $rows instanceof \Illuminate\Contracts\Pagination\Paginator;
    $count = count($paginated ? $rows->items() : $rows);
    $kept = collect(request()->query())->only(['statut', 'tri', 'sens'])->filter(fn ($value) => is_string($value));
    $current = request()->query($searchParam);
@endphp
<section {{ $attributes->except('id')->class(['rounded-box border border-base-300 bg-base-100']) }} x-data="adminTable">
    @if ($search || isset($filters))
        <form method="get" class="flex flex-wrap items-end gap-3 border-b border-base-300 p-4" role="search">
            @foreach ($kept as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            @if ($search)
                <label class="input w-full sm:w-72">
                    <x-admin.icon name="search" class="size-4" />
                    <span class="sr-only">{{ $search }}</span>
                    <input type="search" name="{{ $searchParam }}" value="{{ is_string($current) ? $current : '' }}" placeholder="{{ $search }}">
                </label>
            @endif
            {{ $filters ?? '' }}
            <button class="btn btn-neutral btn-outline">Filtrer</button>
        </form>
    @endif

    @if ($bulkAction && isset($bulk))
        <form method="post" action="{{ $bulkAction }}" id="{{ $tableId }}-bulk" x-show="selected > 0" x-cloak class="flex flex-wrap items-center gap-3 border-b border-base-300 bg-base-200 p-3">
            @csrf
            <span role="status"><span x-text="selected"></span> sélectionné(s)</span>
            {{ $bulk }}
        </form>
    @endif

    @if ($count === 0)
        <x-admin.empty-state :title="$empty" />
    @else
        <div class="overflow-x-auto">
            <table class="table table-zebra" x-on:change="refresh()">
                <caption class="sr-only">{{ $caption }}</caption>
                <thead>
                    <tr>
                        @if ($bulkAction)
                            <th class="w-px"><input type="checkbox" class="checkbox checkbox-sm" data-select-all aria-label="Tout sélectionner" x-on:change="toggleAll($event.target.checked)"></th>
                        @endif
                        @foreach ($columns as $key => $column)
                            @php($column = is_array($column) ? $column : ['label' => $column])
                            @php($sorted = $sort && $sort->column === $key)
                            <th scope="col" class="{{ $column['class'] ?? '' }}" @if ($sorted) aria-sort="{{ $sort->direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                @if ($sort && ($column['sortable'] ?? false))
                                    <a href="{{ $sort->url($key) }}" class="inline-flex items-center gap-1 link-hover">{{ $column['label'] }}<x-admin.icon :name="$sorted ? 'sort-'.$sort->direction : 'sort'" class="size-4" /></a>
                                @else
                                    {{ $column['label'] }}
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>{{ $slot }}</tbody>
            </table>
        </div>
    @endif

    @if ($paginated && $rows->hasPages())
        <x-admin.pagination :paginator="$rows" class="border-t border-base-300 p-4" />
    @endif
</section>

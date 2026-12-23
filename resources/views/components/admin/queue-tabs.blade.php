{{--
    Onglets de statut d'une file. `statuses` : cas de l'enum, dans l'ordre voulu ; `counts` : valeur => nombre ;
    `current` : valeur active, ou null pour « Tous ». Paramètre d'URL : ?statut=.
    Libellé de l'onglet : `tabLabel()` du cas s'il existe, sinon `label()`. `total` : nombre de « Tous », s'il n'est pas
    la somme des onglets (onglet hors de « Tous », comme les publications retirées).
--}}
@props(['statuses', 'counts' => [], 'current' => null, 'param' => 'statut', 'all' => true, 'total' => null])
@php
    $tabs = $all ? [['value' => null, 'label' => 'Tous', 'count' => $total ?? array_sum($counts)]] : [];
    foreach ($statuses as $status) {
        $tabs[] = ['value' => $status->value, 'label' => method_exists($status, 'tabLabel') ? $status->tabLabel() : $status->label(), 'count' => $counts[$status->value] ?? 0];
    }
@endphp
<nav aria-label="Filtrer par statut" {{ $attributes->class(['overflow-x-auto']) }}>
    <div class="tabs tabs-border min-w-max">
        @foreach ($tabs as $tab)
            <a href="{{ request()->fullUrlWithQuery([$param => $tab['value'], 'page' => null]) }}"
               @class(['tab gap-2', 'tab-active font-semibold' => $tab['value'] === $current, 'text-base-content/80' => $tab['value'] !== $current])
               @if ($tab['value'] === $current) aria-current="page" @endif>
                {{ $tab['label'] }} <span class="badge badge-sm tabular-nums">{{ $tab['count'] }}</span>
            </a>
        @endforeach
    </div>
</nav>

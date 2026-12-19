{{--
    Onglets. Deux usages :
    - liens : tabs = [clé => ['label' => …, 'href' => …]] ; chaque onglet est une page ;
    - Alpine : tabs = [clé => 'Libellé'], dans un parent x-data="portailTabs('clé')", avec <x-portail.tab-panel name="clé">.
    - filtre Alpine : `panel` = id de l'unique panneau commun à tous les onglets (role="tabpanel" écrit dans la page).
    `label` nomme le groupe, `id` distingue plusieurs groupes dans une page.
--}}
@props(['tabs', 'active' => null, 'label', 'id' => 'onglet', 'panel' => null])
@php($asLinks = is_array(reset($tabs)))
@if ($asLinks)
<nav {{ $attributes->merge(['class' => 'ep-tabs', 'aria-label' => $label]) }}>
    @foreach ($tabs as $key => $tab)
        <a href="{{ $tab['href'] }}" @class(['ep-tab', 'on' => $key === $active]) @if ($key === $active) aria-current="page" @endif>{{ $tab['label'] }}</a>
    @endforeach
</nav>
@else
<div {{ $attributes->merge(['class' => 'ep-tabs', 'role' => 'tablist', 'aria-label' => $label]) }} @keydown="move($event)">
    @foreach ($tabs as $key => $text)
        <button type="button" role="tab" id="{{ $id }}-{{ $key }}" data-tab="{{ $key }}" aria-controls="{{ $panel ?? $id.'-'.$key.'-panneau' }}" @class(['ep-tab', 'on' => $key === $active]) aria-selected="{{ $key === $active ? 'true' : 'false' }}" tabindex="{{ $key === $active ? 0 : -1 }}" @click="tab = $el.dataset.tab" :class="{ on: tab === $el.dataset.tab }" :aria-selected="tab === $el.dataset.tab ? 'true' : 'false'" :tabindex="tab === $el.dataset.tab ? 0 : -1">{{ $text }}</button>
    @endforeach
</div>
@endif

{{-- Panneau d'un onglet Alpine de <x-portail.tabs>. `active` : panneau affiché au chargement. --}}
@props(['name', 'active' => false, 'id' => 'onglet'])
<div role="tabpanel" id="{{ $id }}-{{ $name }}-panneau" aria-labelledby="{{ $id }}-{{ $name }}" tabindex="0" data-tab="{{ $name }}" x-show="tab === $el.dataset.tab" @unless ($active) x-cloak @endunless {{ $attributes }}>{{ $slot }}</div>

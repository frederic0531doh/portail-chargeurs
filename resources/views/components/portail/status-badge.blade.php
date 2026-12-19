{{--
    Pastille de statut. `status` : enum du domaine avec label() et color(), color() renvoyant ok, wait, info ou draft.
    À défaut, `label` et `color`. Une couleur inconnue donne la pastille neutre.
--}}
@props(['status' => null, 'label' => null, 'color' => null])
@php
    if (is_object($status)) {
        $label ??= method_exists($status, 'label') ? $status->label() : null;
        $color ??= method_exists($status, 'color') ? $status->color() : null;
    }
    $tone = in_array($color, ['ok', 'wait', 'info', 'draft'], true) ? $color : 'draft';
@endphp
<span {{ $attributes->merge(['class' => 'st st--'.$tone]) }}>{{ $label ?? $slot }}</span>

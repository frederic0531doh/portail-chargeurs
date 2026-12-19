{{--
    Bouton. `href` => lien, sinon <button>. Variantes : dark (orange, action principale), blue, white, line, ghost.
    Texte blanc sur orange : règle de l'OIC (contraste 2,7:1, signalé, à ne pas modifier ici).
--}}
@props(['href' => null, 'variant' => 'dark', 'icon' => null, 'small' => false, 'type' => 'button'])
@php
    $class = \Illuminate\Support\Arr::toCssClasses(['ep-pill', 'ep-pill--'.$variant, 'ep-pill--sm' => $small]);
@endphp
@if ($href !== null)
<a href="{{ $href }}" {{ $attributes->merge(['class' => $class]) }}>{{ $slot }}@if ($icon)<span class="ep-dot"><x-portail.icon :name="$icon" :size="$small ? 14 : 17" stroke="2" /></span>@endif</a>
@else
<button type="{{ $type }}" {{ $attributes->merge(['class' => $class]) }}>{{ $slot }}@if ($icon)<span class="ep-dot"><x-portail.icon :name="$icon" :size="$small ? 14 : 17" stroke="2" /></span>@endif</button>
@endif

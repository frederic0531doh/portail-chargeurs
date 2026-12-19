{{--
    Formulaire replié, ouvert par un clic : sert aussi de confirmation avant une action forte. Fonctionne sans JavaScript.
    `context` : à qui ou à quoi s'applique l'action, pour les lecteurs d'écran. `danger` : action qui retire quelque chose.
--}}
@props(['label', 'context' => null, 'open' => false, 'danger' => false])
<details {{ $attributes->class(['more', 'more--danger' => $danger])->merge(['open' => $open]) }}>
    <summary>{{ $label }}@if ($context)<span class="sr-only"> {{ $context }}</span>@endif</summary>
    <div class="more-body">{{ $slot }}</div>
</details>

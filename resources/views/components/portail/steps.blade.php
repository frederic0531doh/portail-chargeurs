{{--
    Étapes numérotées. `current` : étape en cours, à partir de 1. `done` : numéros des étapes complètes ; à défaut, celles
    qui précèdent. `links` : numéro => adresse, pour revenir à une étape.
--}}
@props(['steps', 'current' => 1, 'label' => null, 'done' => null, 'links' => []])
<ol {{ $attributes->merge(['class' => 'steps', 'style' => 'list-style: none; margin: 0; padding: 0', 'aria-label' => $label]) }}>
    @foreach (array_values($steps) as $index => $step)
        @php
            $number = $index + 1;
            $isDone = $number !== $current && ($done === null ? $number < $current : in_array($number, $done, true));
        @endphp
        <li @class(['step', 'done' => $isDone, 'on' => $number === $current]) @if ($number === $current) aria-current="step" @endif>@isset ($links[$number])<a href="{{ $links[$number] }}">@endisset<b aria-hidden="true">{{ $isDone ? '✓' : $number }}</b>{{ $step }}@if ($isDone)<span class="sr-only"> ({{ __('portail.step_done') }})</span>@endif @isset ($links[$number])</a>@endisset</li>
    @endforeach
</ol>

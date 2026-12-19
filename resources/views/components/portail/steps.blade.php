{{-- Étapes numérotées. `current` : étape en cours, à partir de 1. --}}
@props(['steps', 'current' => 1, 'label' => null])
<ol {{ $attributes->merge(['class' => 'steps', 'style' => 'list-style: none; margin: 0; padding: 0', 'aria-label' => $label]) }}>
    @foreach (array_values($steps) as $index => $step)
        @php($number = $index + 1)
        <li @class(['step', 'done' => $number < $current, 'on' => $number === $current]) @if ($number === $current) aria-current="step" @endif><b>{{ $number < $current ? '✓' : $number }}</b>{{ $step }}</li>
    @endforeach
</ol>

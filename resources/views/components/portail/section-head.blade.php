{{-- Surtitre numéroté + titre (fin en couleur : `accent`) + chapô ; le slot se place à droite (onglets, actions). --}}
@props(['title', 'eyebrow' => null, 'accent' => null, 'lead' => null, 'dark' => false, 'level' => 2])
<div {{ $attributes->merge(['class' => 'ep-head']) }}>
    <div>
        @if ($eyebrow)<span class="mx-eyebrow" @style(['color: #F27E2F' => $dark])>{{ $eyebrow }}</span>@endif
        <h{{ $level }} class="ep-h2" @style(['color: #FFFFFF' => $dark])>{{ $title }}@if ($accent) <span style="color: {{ $dark ? '#F27E2F' : '#065495' }}">{{ $accent }}</span>@endif</h{{ $level }}>
        @if ($lead)<p class="ep-lead" @style(['color: #D5DEEA' => $dark])>{{ $lead }}</p>@endif
    </div>
    {{ $slot }}
</div>

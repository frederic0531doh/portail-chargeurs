{{-- Titre d'un écran de l'espace chargeur ; le slot se place à droite (onglets, actions). --}}
@props(['title', 'eyebrow' => null, 'text' => null, 'demo' => false])
<div class="pagetitle">
    <div>
        @if ($eyebrow)<span class="mx-eyebrow">{{ $eyebrow }}</span>@endif
        <h1 class="ep-h2">{{ $title }}</h1>
        @if ($text)<p class="ep-sm">{{ $text }}</p>@endif
        @if ($demo)<span><span class="tag-demo">{{ __('portail.example_data') }}</span></span>@endif
    </div>
    {{ $slot }}
</div>

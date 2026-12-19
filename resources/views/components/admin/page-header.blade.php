{{-- Titre de page. Slot : actions à droite. --}}
@props(['title', 'eyebrow' => null, 'subtitle' => null])
<header {{ $attributes->class(['flex flex-wrap items-end justify-between gap-4']) }}>
    <div class="min-w-0">
        @if ($eyebrow)
            <p class="admin-eyebrow">{{ $eyebrow }}</p>
        @endif
        <h1 class="admin-title break-words">{{ $title }}</h1>
        @if ($subtitle)
            <p class="mt-1 text-base-content/70">{{ $subtitle }}</p>
        @endif
    </div>
    @if ($slot->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</header>

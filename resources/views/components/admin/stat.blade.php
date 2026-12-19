{{-- Chiffre clé, à placer dans une grille. `url` : lien vers la file, si le module existe. --}}
@props(['label', 'value', 'hint' => null, 'icon' => null, 'url' => null])
<div {{ $attributes->class(['stat rounded-box border border-base-300 bg-base-100']) }}>
    @if ($icon)
        <div class="stat-figure text-primary"><x-admin.icon :name="$icon" class="size-7" /></div>
    @endif
    <div class="stat-title whitespace-normal text-base-content/80">{{ $label }}</div>
    <div class="stat-value text-3xl tabular-nums">
        @if ($url)
            <a class="link-hover" href="{{ $url }}">{{ is_int($value) ? number_format($value, 0, ',', "\u{202F}") : $value }}</a>
        @else
            {{ is_int($value) ? number_format($value, 0, ',', "\u{202F}") : $value }}
        @endif
    </div>
    @if ($hint)
        <div class="stat-desc whitespace-normal text-base-content/70">{{ $hint }}</div>
    @endif
</div>

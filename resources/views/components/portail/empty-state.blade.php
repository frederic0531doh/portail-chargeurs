{{-- État vide. Le slot reçoit l'action proposée. --}}
@props(['title', 'text' => null, 'icon' => 'box'])
<div {{ $attributes->merge(['class' => 'empty']) }}>
    <span class="pt-ic"><x-portail.icon :name="$icon" /></span>
    <p class="ep-h4">{{ $title }}</p>
    @if ($text)<p class="ep-sm">{{ $text }}</p>@endif
    {{ $slot }}
</div>

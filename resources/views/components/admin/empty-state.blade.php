@props(['title', 'text' => null, 'icon' => 'inbox'])
<div {{ $attributes->class(['flex flex-col items-center gap-2 px-4 py-10 text-center text-base-content/70']) }}>
    <x-admin.icon :name="$icon" class="size-9" />
    <p class="font-semibold text-base-content">{{ $title }}</p>
    @if ($text)
        <p>{{ $text }}</p>
    @endif
    {{ $slot }}
</div>

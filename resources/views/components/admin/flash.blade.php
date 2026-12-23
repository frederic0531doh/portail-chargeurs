{{-- Messages flash `success`, `info`, `warning` et `error`. `inline` : dans la page plutôt qu'en toast. Un envoi trop gros pour PHP (?envoi=trop-volumineux, sans session) s'affiche en `error`. --}}
@props(['inline' => false])
@php
    $tooLarge = App\Support\Admin\UploadLimit::isTooLargeReturn(request()) ? App\Support\Admin\UploadLimit::tooLargeMessage() : null;
    $messages = collect(['success' => 'alert-success', 'info' => 'alert-info', 'warning' => 'alert-warning', 'error' => 'alert-error'])
        ->map(fn ($class, $key) => ['class' => $class, 'text' => $key === 'error' && ! is_string(session($key)) ? $tooLarge : session($key), 'sticky' => in_array($key, ['warning', 'error'])])
        ->filter(fn ($message) => is_string($message['text']) && $message['text'] !== '');
@endphp
@if (! $inline || $messages->isNotEmpty())
<div @class(['flex flex-col gap-2' => $inline, 'toast toast-top toast-end z-50 mt-16 max-w-full whitespace-normal' => ! $inline]) aria-live="polite">
    @foreach ($messages as $message)
        <div x-data="{ open: true }" x-show="open" @if (! $message['sticky'] && ! $inline) x-init="setTimeout(() => open = false, 8000)" @endif class="alert {{ $message['class'] }}" @if ($message['sticky']) role="alert" @endif>
            <span class="font-medium">{{ $message['text'] }}</span>
            @unless ($inline)
                <button type="button" class="btn btn-ghost btn-sm btn-square" x-on:click="open = false" aria-label="Fermer le message"><x-admin.icon name="close" class="size-4" /></button>
            @endunless
        </div>
    @endforeach
</div>
@endif

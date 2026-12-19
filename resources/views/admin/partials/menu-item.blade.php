{{-- Module du menu : un lien s'il est livré, sinon un libellé « à venir ». --}}
@php($tag = $url ? 'a' : 'span')
<{{ $tag }} @if ($url) href="{{ $url }}" @endif @class(['menu-active' => $active, 'pointer-events-none' => ! $url]) @if ($active) aria-current="page" @endif>
    <x-admin.icon :name="$module->icon()" />
    <span class="min-w-0 flex-1">{{ $module->label() }}@unless ($url) <span class="block text-xs text-white/70">à venir</span>@endunless</span>
    @if ($count)
        <span class="badge badge-sm badge-warning font-semibold tabular-nums" data-queue="{{ $module->value }}">{{ $count }}<span class="sr-only"> à traiter</span></span>
    @endif
</{{ $tag }}>

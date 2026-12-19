@props(['label', 'value', 'note' => null, 'unit' => null, 'href' => null])
@php($tag = $href ? 'a' : 'div')
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'kpi']) }}><span class="ep-sm">{{ $label }}</span><span class="v">{{ $value }}@if ($unit) <small>{{ $unit }}</small>@endif</span>@if ($note)<span class="ep-xs">{{ $note }}</span>@endif</{{ $tag }}>

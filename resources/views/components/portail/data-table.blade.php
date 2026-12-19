{{-- Tableau. `columns` : liste de libellés, ou [libellé => largeur] ; le slot contient les <tr>. `caption` est lue par les lecteurs d'écran. --}}
@props(['columns', 'caption', 'minWidth' => '640px'])
@php($hasWidths = ! array_is_list($columns))
<div class="ep-scroll" tabindex="0" role="region" aria-label="{{ $caption }}">
    <table {{ $attributes->merge(['class' => 'dt', 'style' => 'min-width: '.$minWidth]) }}>
        <caption class="sr-only">{{ $caption }}</caption>
        <thead><tr>
            @foreach ($columns as $column => $value)
                <th scope="col" @if ($hasWidths) style="width: {{ $value }}" @endif>{{ $hasWidths ? $column : $value }}</th>
            @endforeach
        </tr></thead>
        <tbody>{{ $slot }}</tbody>
    </table>
</div>

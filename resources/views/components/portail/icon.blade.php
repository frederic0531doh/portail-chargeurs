{{-- Icônes de la maquette (tracés au trait, 24 × 24). Les 12 premières portent la clé du service. --}}
@props(['name', 'size' => null, 'stroke' => 1.8])
@php
    $paths = [
        'bsc' => 'M7 3h7l5 5v13H7zM14 3v5h5M10 14l2 2 4-4',
        'dut' => 'M2 7h12v9H2zM14 10h4l3 3v3h-7M5 18.5a1.5 1.5 0 1 0 3 0a1.5 1.5 0 1 0-3 0M16 18.5a1.5 1.5 0 1 0 3 0a1.5 1.5 0 1 0-3 0',
        'fret' => 'M4 8h14l-3-3M20 16H6l3 3',
        'geo' => 'M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21zM12 12a2.5 2.5 0 1 0 0-5a2.5 2.5 0 0 0 0 5z',
        'sysanev' => 'M4 20V11M10 20V5M16 20v-6M2 20h20',
        'parc' => 'M4 4h16v16H4zM9.5 16.5v-9h3.5a3 3 0 0 1 0 6H9.5',
        'erd' => 'M3 21V9l9-5 9 5v12M7 21v-8h10v8M7 17h10',
        'transit' => 'M3 6h8v8H3zM11 10h9M17 7l3 3-3 3M5 18h14',
        'esc' => 'M12 3l8 3v6c0 4.8-3.4 7.9-8 9-4.6-1.1-8-4.2-8-9V6zM9 12l2 2 4-4',
        'carte' => 'M3 6h18v12H3zM3 10h18M7 15h4',
        'form' => 'M2 9l10-5 10 5-10 5zM6 11v5c3 2 9 2 12 0v-5',
        'otl' => 'M3 12h4l3-7 4 14 3-7h4',
        'dash' => 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
        'arrow' => 'M5 12h14M13 6l6 6-6 6',
        'external' => 'M7 17L17 7M9 7h8v8',
        'chevron' => 'M6 9l6 6 6-6',
        'plus' => 'M12 5v14M5 12h14',
        'login' => 'M10 4H4v16h6M14 8l4 4-4 4M18 12H9',
        'search' => 'M11 18a7 7 0 1 0 0-14a7 7 0 0 0 0 14zM20 20l-4-4',
        'bell' => 'M6 16v-5a6 6 0 0 1 12 0v5l2 2H4zM10 21h4',
        'ticket' => 'M4 6h16v4a2 2 0 0 0 0 4v4H4v-4a2 2 0 0 0 0-4z',
        'lock' => 'M6 11h12v10H6zM8 11V8a4 4 0 0 1 8 0v3',
        'eye' => 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12zM12 15a3 3 0 1 0 0-6a3 3 0 0 0 0 6z',
        'download' => 'M12 4v12M6 11l6 6 6-6M5 20h14',
        'org' => 'M4 21V4h10v17M14 10h6v11M2 21h20M8 8h2M8 12h2M8 16h2',
        'check' => 'M5 12.5l5 5L19.5 7',
        'cross' => 'M6 6l12 12M18 6L6 18',
        'box' => 'M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10',
    ];
@endphp
@isset($paths[$name])
<svg {{ $attributes->merge(['width' => $size, 'height' => $size]) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $stroke }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $paths[$name] }}"></path></svg>
@endisset

{{-- Squelette HTML commun aux layouts portail-public et portail-app. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Une page d'erreur peut s'afficher avant l'ouverture de la session. --}}
    @if (request()->hasSession())<meta name="csrf-token" content="{{ csrf_token() }}">@endif

    <title>{{ isset($title) ? $title.' — '.__('portail.name') : __('portail.name').' — '.__('portail.oic') }}</title>
    @if (filled($description ?? null))<meta name="description" content="{{ $description }}">@endif

    <link rel="icon" type="image/png" href="{{ asset('images/portail/favicon-oic.png') }}">
    {{-- Polices : resources/css/fonts.css. Aucune ressource externe, car une adresse peut contenir un jeton. --}}
    @vite(['resources/css/portail.css', 'resources/js/portail.js'])
    {{-- Sans JavaScript, les panneaux repliés restent lisibles. --}}
    <noscript><style>[x-cloak]{display:block !important}</style></noscript>
    @stack('styles')
</head>
<body class="ep">
    <a href="#contenu" class="skip">{{ __('portail.skip') }}</a>
    @yield('body')
    @stack('scripts')
</body>
</html>

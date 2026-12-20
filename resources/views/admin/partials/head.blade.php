<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex, nofollow">
<title>{{ isset($title) ? $title.' — ' : '' }}Administration du Portail des Chargeurs</title>
<link rel="icon" type="image/png" href="{{ asset('images/portail/favicon-oic.png') }}">
{{-- Thème choisi par l'agent, appliqué avant l'affichage. --}}
<script>try { const t = localStorage.getItem('portail-admin-theme'); if (['oic', 'oic-dark'].includes(t)) document.documentElement.dataset.theme = t; } catch {}</script>
@vite(['resources/css/admin.css', 'resources/js/admin.js'])

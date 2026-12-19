{{-- Documents PDF (dompdf). Modèle provisoire : la mise en page officielle est [à fournir] par l'OIC. --}}
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        @page { margin: 22mm 18mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #14213d; }
        h1 { font-size: 17px; margin: 0 0 4px; }
        h2 { font-size: 12px; margin: 16px 0 5px; }
        .provisional { border: 1.5px solid #b45309; color: #b45309; padding: 7px 10px; margin-bottom: 16px; font-weight: bold; text-align: center; }
        .reference { font-size: 14px; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; vertical-align: top; word-wrap: break-word; }
        th { width: 34%; background: #f1f5f9; font-weight: normal; }
        footer { margin-top: 20px; font-size: 9px; color: #475569; }
    </style>
</head>
<body>
    <div class="provisional">Modèle provisoire — [à fournir]</div>
    @yield('content')
    <footer>{{ config('portail.settings.contact.name') }}</footer>
</body>
</html>

{{--
    Carte du chargeur en PDF (dompdf), dans le style de l'OIC : recto (bleu nuit, logo, raison sociale, numéro, validité,
    QR code) puis informations et mentions. Habillage officiel, format et mentions de la carte : [à fournir] par l'OIC.
    Document autonome, sans pdf.layout : dompdf ne lit ni flexbox ni grille, d'où les tableaux.
--}}
@php
    use App\Support\DisplayDate;
    use App\Support\ShipperCard\CardQrCode;

    $logo = public_path('images/portail/logo-oic-blanc.png');
    $logo = is_file($logo) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logo)) : null;
    $organization = $card->organization;
    $issued = DisplayDate::format($card->issued_at, 'DD/MM/YYYY') ?? '—';
    $expires = DisplayDate::format($card->expires_at, 'DD/MM/YYYY') ?? '—';
    $qr = CardQrCode::dataUri($card);
@endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Carte du chargeur {{ $card->number }}</title>
    <style>
        @page { margin: 18mm 16mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #1F2A37; }
        .provisional { border: 1.5px solid #B4500E; color: #B4500E; padding: 6px 10px; margin-bottom: 14px; font-weight: bold; text-align: center; font-size: 9px; }
        .card { width: 100%; background: #061A33; color: #FFFFFF; border-radius: 14px; }
        .card td { padding: 0; vertical-align: top; }
        .card .inner { padding: 18px 22px 14px; }
        .eyebrow { font-size: 8.5px; font-weight: bold; letter-spacing: 2px; text-transform: uppercase; color: #FFA765; text-align: right; }
        .name { font-size: 18px; font-weight: bold; line-height: 22px; margin: 26px 0 4px; }
        .number { font-size: 13px; letter-spacing: 2px; color: #D5DEEA; margin: 0 0 4px; }
        .meta { font-size: 9.5px; color: #BDC8DC; margin: 0; }
        .qr { background: #FFFFFF; border-radius: 8px; padding: 5px; }
        .stripes td { height: 3px; width: 28px; padding: 0; }
        .stripes .gap { width: 4px; }
        h1 { font-size: 15px; color: #061A33; margin: 20px 0 8px; }
        table.info { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.info th, table.info td { border-bottom: 1px solid #DCE5EF; padding: 6px 4px; text-align: left; vertical-align: top; word-wrap: break-word; }
        table.info th { width: 36%; font-weight: normal; color: #4A4C4E; }
        table.info td { font-weight: bold; color: #061A33; }
        .check { margin-top: 14px; padding: 10px 12px; border-left: 3px solid #065495; background: #F5F8FC; }
        .mentions { margin-top: 14px; font-size: 9px; color: #4A4C4E; }
        footer { margin-top: 18px; padding-top: 8px; border-top: 2px solid #F27E2F; font-size: 8.5px; color: #4A4C4E; }
    </style>
</head>
<body>
    <div class="provisional">Modèle provisoire — habillage officiel de la carte [à fournir] par l’OIC</div>

    <table class="card" cellspacing="0" cellpadding="0">
        <tr><td>
            <div class="inner">
                <table width="100%" cellspacing="0" cellpadding="0">
                    <tr>
                        <td>@if ($logo)<img src="{{ $logo }}" alt="Office Ivoirien des Chargeurs" height="34">@else<b>Office Ivoirien des Chargeurs</b>@endif</td>
                        <td class="eyebrow">Carte du chargeur</td>
                    </tr>
                </table>
                <table width="100%" cellspacing="0" cellpadding="0">
                    <tr>
                        <td>
                            <p class="name">{{ $organization->legal_name }}</p>
                            <p class="number">N° {{ $card->number ?: '[à fournir]' }}</p>
                            <p class="meta">{{ implode(' · ', array_filter([$organization->profile?->label(), 'valide jusqu’au '.$expires])) }}</p>
                        </td>
                        <td width="96" style="text-align: right; vertical-align: bottom;">
                            @if ($qr)<div class="qr"><img src="{{ $qr }}" width="84" height="84" alt=""></div>@endif
                        </td>
                    </tr>
                </table>
                <table class="stripes" cellspacing="0" cellpadding="0" style="margin-top: 14px;">
                    <tr><td style="background: #F27E2F;"></td><td class="gap"></td><td style="background: #FFFFFF;"></td><td class="gap"></td><td style="background: #46A24B;"></td></tr>
                </table>
            </div>
        </td></tr>
    </table>

    <h1>Informations de la carte</h1>
    <table class="info">
        <tr><th>Numéro</th><td>{{ $card->number ?: '[à fournir]' }}</td></tr>
        <tr><th>Raison sociale</th><td>{{ $organization->legal_name }}</td></tr>
        <tr><th>Profil</th><td>{{ $organization->profile?->label() ?? '—' }}</td></tr>
        <tr><th>Compte contribuable (NCC)</th><td>{{ $organization->ncc ?: '—' }}</td></tr>
        <tr><th>Émise le</th><td>{{ $issued }}</td></tr>
        <tr><th>Valable jusqu’au</th><td>{{ $expires }}</td></tr>
    </table>

    <div class="check">
        <b>Vérification</b><br>
        Scannez le QR code pour vérifier que la carte est toujours valable : la page de l’OIC indique son statut à l’instant du contrôle.
    </div>

    <div class="mentions">
        <p>Mentions officielles de la carte : [à fournir]</p>
        <p>Conditions d’utilisation et de renouvellement : [à fournir]</p>
    </div>

    <footer>{{ config('portail.settings.contact.name') }} · Certifié ISO 9001 et ISO 27001 (AFNOR)</footer>
</body>
</html>

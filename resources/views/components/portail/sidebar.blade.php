{{-- AppSidebar.dc.html. Compteurs fournis par App\View\Composers\Portail\ShipperComposer. --}}
@props(['active' => null])
@php
    $card = route('app.card');
    $groups = [
        'sidebar.general' => ['dash' => ['sidebar.dashboard', route('app.dashboard')]],
        'footer.online' => [
            'bsc' => ['services.bsc', route('app.bsc.index')],
            'dut' => ['services.dut', route('app.dut.index')],
            'fret' => ['services.fret', route('app.freight.index')],
            'geo' => ['services.geo', route('app.convoys.index')],
            'sysanev' => ['services.sysanev', $card.'#sysanev'],
        ],
        'footer.field' => [
            'parc' => ['services.parc', route('app.field.index', 'parcs')],
            'erd' => ['services.erd', route('app.field.index', 'entrepot')],
            'transit' => ['services.transit', route('app.field.index', 'transit')],
            'esc' => ['services.esc', route('app.field.index', 'escorte')],
        ],
        'footer.support' => [
            'carte' => ['services.carte', $card],
            'form' => ['services.form', $card.'#seminaires'],
            'otl' => ['services.otl', $card.'#observatoire'],
        ],
    ];
@endphp
<nav class="sb" aria-label="{{ __('portail.sidebar.label') }}">
    <a href="{{ route('app.dashboard') }}" class="sb-logo"><img src="{{ asset('images/portail/logo-oic-blanc.png') }}" alt="{{ __('portail.oic') }}"><span>{{ __('portail.name') }}</span></a>
    @foreach ($groups as $group => $items)
        <div class="sb-grp">
            <span>{{ __('portail.'.$group) }}</span>
            @foreach ($items as $key => [$label, $href])
                @php($count = $counters[$key] ?? 0)
                <a href="{{ $href }}" @class(['sb-a', 'on' => $key === $active]) @if ($key === $active) aria-current="page" @endif><x-portail.icon :name="$key" />{{ __('portail.'.$label) }}@if ($count)<span class="n"><span aria-hidden="true">{{ $count }}</span><span class="sr-only">{{ trans_choice('portail.sidebar.pending', $count) }}</span></span>@endif</a>
            @endforeach
        </div>
    @endforeach
    <div class="sb-grp" style="padding-top: 14px; border-top: 1px solid rgba(255,255,255,.12)">
        {{-- Absent de la maquette : accès à la structure. Le profil s'ouvre depuis la barre supérieure. --}}
        <a href="{{ route('app.organization') }}" @class(['sb-a', 'on' => $active === 'organization']) @if ($active === 'organization') aria-current="page" @endif><x-portail.icon name="org" />{{ __('portail.app.organization') }}</a>
        @php($openTickets = $counters['tickets'] ?? 0)
        <a href="{{ route('app.tickets.index') }}" @class(['sb-a', 'on' => $active === 'tickets']) @if ($active === 'tickets') aria-current="page" @endif><x-portail.icon name="ticket" />{{ __('portail.sidebar.support') }}@if ($openTickets)<span class="n"><span aria-hidden="true">{{ $openTickets }}</span><span class="sr-only">{{ trans_choice('portail.sidebar.tickets_open', $openTickets) }}</span></span>@endif</a>
        <form method="post" action="{{ route('logout') }}" style="margin: 0">@csrf<button type="submit" class="sb-a"><x-portail.icon name="login" />{{ __('portail.sidebar.logout') }}</button></form>
    </div>
</nav>

<div class="drawer-side z-40" id="admin-menu">
    <label for="admin-drawer" class="drawer-overlay" aria-label="Fermer le menu"></label>
    <div data-theme="oic-dark" class="flex min-h-full w-72 flex-col bg-[#061A33] text-white">
        <div class="flex items-center justify-between gap-2 px-5 pt-5 pb-3">
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3">
                <img src="{{ asset('images/portail/logo-oic-blanc.png') }}" alt="OIC" width="76" height="40" class="h-10 w-auto">
                <span class="font-display text-sm leading-tight font-semibold">Portail des Chargeurs<br><span class="font-normal text-white/80">Administration</span></span>
            </a>
            <button type="button" class="btn btn-ghost btn-sm btn-square lg:hidden" data-drawer="close" aria-label="Fermer le menu"><x-admin.icon name="close" /></button>
        </div>
        <nav aria-label="Modules" class="pb-6">
            <ul class="menu w-full gap-0.5 text-white">
                @php($onDashboard = request()->routeIs('admin.dashboard'))
                <li><a href="{{ route('admin.dashboard') }}" @class(['menu-active' => $onDashboard]) @if ($onDashboard) aria-current="page" @endif><x-admin.icon name="home" />Tableau de bord</a></li>
                @foreach ($menu as $group => $modules)
                    <li class="menu-title mt-3 px-3 text-xs tracking-wider text-white/70 uppercase">{{ $group }}</li>
                    @foreach ($modules as $module)
                        <li>@include('admin.partials.menu-item', ['url' => $module->url(), 'count' => $queues[$module->value] ?? 0, 'active' => request()->routeIs($module->ability().'.*')])</li>
                    @endforeach
                @endforeach
            </ul>
        </nav>
    </div>
</div>

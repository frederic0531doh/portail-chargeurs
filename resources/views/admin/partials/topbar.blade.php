<header class="navbar sticky top-0 z-30 gap-x-1 border-b border-base-300 bg-base-100 px-3 sm:gap-x-2 sm:px-6">
    <button type="button" class="btn btn-ghost btn-square lg:hidden" data-drawer="open" aria-controls="admin-menu" aria-label="Ouvrir le menu"><x-admin.icon name="menu" /></button>
    <nav aria-label="Fil d’Ariane" class="breadcrumbs hidden min-w-0 flex-1 text-sm md:block">
        <ul>
            @empty($breadcrumbs)
                <li><span aria-current="page">{{ $title ?? 'Tableau de bord' }}</span></li>
            @else
                <li><a href="{{ route('admin.dashboard') }}">Tableau de bord</a></li>
                @foreach ($breadcrumbs as $crumb)
                    <li>@if ($crumb['url'] ?? null)<a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a>@else<span aria-current="page">{{ $crumb['label'] }}</span>@endif</li>
                @endforeach
            @endempty
        </ul>
    </nav>
    <form action="{{ route('admin.search') }}" method="get" role="search" class="min-w-0 flex-1 md:max-w-72">
        <label class="input w-full">
            <x-admin.icon name="search" class="size-4" />
            <span class="sr-only">{{ auth()->user()->can('admin.dut') ? 'Rechercher une référence ou une immatriculation' : 'Rechercher une référence' }}</span>
            <input type="search" name="q" value="{{ request()->routeIs('admin.search') ? ($term ?? '') : '' }}" placeholder="{{ auth()->user()->can('admin.dut') ? 'Référence ou immatriculation' : (auth()->user()->can('admin.cards') ? 'Référence ou n° de carte' : 'BSC-…, DUT-…, CV-…') }}" minlength="{{ \App\Support\Admin\ReferenceSearch::MIN_LENGTH }}" maxlength="40" required>
        </label>
    </form>
    <button type="button" class="btn btn-ghost btn-square" data-theme-toggle aria-label="Changer de thème (clair ou sombre)"><x-admin.icon name="theme" /></button>

    <details class="dropdown dropdown-end" data-dropdown>
        <summary class="btn btn-ghost btn-square" aria-label="Notifications : {{ $unreadCount }} non lue(s)">
            <span class="indicator">
                <x-admin.icon name="bell" />
                @if ($unreadCount)<span class="badge badge-xs badge-error indicator-item tabular-nums">{{ min($unreadCount, 99) }}</span>@endif
            </span>
        </summary>
        <div class="dropdown-content z-50 mt-2 w-80 max-w-[85vw] rounded-box border border-base-300 bg-base-100 p-4 shadow-lg">
            <h2 class="font-semibold">Notifications</h2>
            @forelse ($unreadNotifications as $notification)
                <div class="border-b border-base-300 py-2 text-sm">
                    <p class="font-medium">{{ $notification->data['title'] ?? 'Notification' }}</p>
                    <p>{{ $notification->data['body'] ?? '' }}</p>
                    @php($uuid = is_string($notification->data['uuid'] ?? null) && \Illuminate\Support\Str::isUuid($notification->data['uuid']) ? $notification->data['uuid'] : null)
                    @php($link = $uuid === null ? null : match ($notification->data['type'] ?? null) {
                        'ticket' => Route::has('admin.tickets.show') && auth()->user()->can('admin.tickets') ? route('admin.tickets.show', $uuid) : null,
                        'payment' => Route::has('admin.payments.show') && auth()->user()->can('admin.payments') ? route('admin.payments.show', $uuid) : null,
                        default => null,
                    })
                    @if ($link)<a class="link link-primary" href="{{ $link }}">Ouvrir {{ $notification->data['reference'] ?? 'le dossier' }}</a>@endif
                    <p class="text-base-content/70">{{ \App\Support\DisplayDate::format($notification->created_at, 'DD/MM/YYYY HH:mm') }}</p>
                </div>
            @empty
                <p class="py-2 text-sm text-base-content/70">Aucune notification non lue.</p>
            @endforelse
            @if ($unreadCount)
                <form method="post" action="{{ route('admin.inbox.read') }}" class="mt-3">
                    @csrf
                    <button class="btn btn-sm w-full">Tout marquer comme lu ({{ $unreadCount }})</button>
                </form>
            @endif
        </div>
    </details>

    <details class="dropdown dropdown-end" data-dropdown>
        <summary class="btn btn-ghost btn-square" aria-label="Mon compte : {{ $agent->name }}"><x-admin.icon name="user" /></summary>
        <div class="dropdown-content z-50 mt-2 w-72 max-w-[85vw] rounded-box border border-base-300 bg-base-100 p-2 shadow-lg">
            <div class="px-3 py-2">
                <p class="font-semibold">{{ $agent->name }}</p>
                <p class="text-sm text-base-content/70">{{ $agent->staffRoles->map(fn ($assigned) => $assigned->role->label())->join(', ') }}</p>
            </div>
            <div class="flex flex-col">
                <a class="btn btn-ghost justify-start" href="{{ route('admin.two-factor.setup') }}"><x-admin.icon name="lock" />Double authentification</a>
                <a class="btn btn-ghost justify-start" href="{{ route('home') }}" target="_blank" rel="noopener"><x-admin.icon name="external" />Voir le portail</a>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button class="btn btn-ghost w-full justify-start"><x-admin.icon name="logout" />Se déconnecter</button>
                </form>
            </div>
        </div>
    </details>
</header>

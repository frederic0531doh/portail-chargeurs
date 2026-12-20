{{-- AppTopbar.dc.html. Utilisateur, structure et notifications fournis par ShipperComposer. --}}
<div class="tb" style="color: #1F2A37; padding: 4px 0">
    <form role="search" class="tb-search" method="get" action="{{ route('app.dashboard') }}">
        <label for="gs" class="sr-only">{{ __('portail.topbar.search') }}</label>
        <x-portail.icon name="search" size="20" stroke="2" />
        <input id="gs" name="q" type="search" maxlength="100" value="{{ is_string(request()->query('q')) ? request()->query('q') : '' }}" placeholder="{{ __('portail.topbar.placeholder') }}">
    </form>
    <div class="pt-actions">
        <x-portail.lang-switch light />
        <a href="{{ route('app.notifications') }}" class="tb-icon" aria-label="{{ trans_choice('portail.topbar.notifications', $unread) }}"><x-portail.icon name="bell" size="20" />@if ($unread)<i></i>@endif</a>
        @if ($organizations->count() > 1)
            {{-- Absent de la maquette. S'ouvre aussi sans JavaScript ; Alpine le ferme avec Échap, au clic ou au focus ailleurs. --}}
            <details class="os" x-data @keydown.escape="if ($el.open) { $el.open = false; $el.querySelector('summary').focus() }" @click.outside="$el.open = false" @focusout="if ($event.relatedTarget && ! $el.contains($event.relatedTarget)) $el.open = false">
                <summary><x-portail.icon name="org" size="20" /><span class="os-name"><span>{{ __('portail.organization.switch.current') }}</span><b>{{ $organization->legal_name }}</b><span class="sr-only">, {{ __('portail.organization.switch.title') }}</span></span><x-portail.icon name="chevron" size="18" stroke="2" class="os-chevron" /></summary>
                <div class="os-panel">
                    <p class="ep-label">{{ __('portail.organization.switch.title') }}</p>
                    <x-portail.organization-choices :organizations="$organizations" :current="$organization" />
                    <p class="ep-xs">{{ __('portail.organization.switch.note') }}</p>
                </div>
            </details>
        @endif
        <a href="{{ route('app.profile') }}" class="tb-user"><span class="tb-av" aria-hidden="true">{{ $userInitials }}</span><span style="display: flex; flex-direction: column; line-height: 1.25"><b style="font-size: 14px; font-weight: 600">{{ $userName }}</b><span style="font-size: 12.5px; color: #4A4C4E">@if ($organizations->count() > 1){{ $role->label() }}@elseif ($organization){{ $organization->legal_name }} · {{ $organization->profile->label() }}@endif</span></span></a>
    </div>
</div>

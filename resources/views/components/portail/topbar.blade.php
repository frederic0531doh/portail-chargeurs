{{-- AppTopbar.dc.html. Utilisateur, structure et notifications fournis par ShipperComposer. --}}
<div class="tb" style="color: #1F2A37; padding: 4px 0">
    <form role="search" class="tb-search" method="get" action="{{ route('app.dashboard') }}">
        <label for="gs" class="sr-only">{{ __('portail.topbar.search') }}</label>
        <x-portail.icon name="search" size="20" stroke="2" />
        <input id="gs" name="q" type="search" maxlength="100" value="{{ is_string(request()->query('q')) ? request()->query('q') : '' }}" placeholder="{{ __('portail.topbar.placeholder') }}">
    </form>
    <div class="pt-actions">
        <x-portail.lang-switch light />
        <a href="{{ route('app.notifications') }}" class="tb-icon" aria-label="{{ trans_choice('portail.topbar.notifications', $counters['notifications']) }}"><x-portail.icon name="bell" size="20" />@if ($counters['notifications'])<i></i>@endif</a>
        <a href="{{ route('app.profile') }}" class="tb-user"><span class="tb-av" aria-hidden="true">{{ $userInitials }}</span><span style="display: flex; flex-direction: column; line-height: 1.25"><b style="font-size: 14px; font-weight: 600">{{ $userName }}</b><span style="font-size: 12.5px; color: #4A4C4E">{{ $organization['legal_name'] }} · {{ $organization['profile'] }}</span></span></a>
    </div>
</div>

{{--
    Centre de notifications (sans source dans la maquette : décliné des listes de l'espace). Notifications en base de la
    personne connectée, présentées par NotificationScreen ; « Voir » ouvre l'objet et marque la notification comme lue.
--}}
@php
    use App\Http\Controllers\Portail\App\NotificationController;
    use App\Http\Controllers\Portail\Support\BscScreen;

    $tabs = [null => 'unread', NotificationController::ALL => 'all'];
@endphp
@extends('layouts.portail-app', ['active' => 'notifications', 'title' => __('portail.app.notifications')])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.app.account')" :title="__('portail.app.notifications')" :text="__('portail.notifications.lead')">
        @if ($unreadCount > 0)
            <form method="post" action="{{ route('app.notifications.read-all') }}" data-once>
                @csrf
                <x-portail.pill type="submit" variant="line" icon="check">{{ __('portail.notifications.read_all') }}</x-portail.pill>
            </form>
        @endif
    </x-portail.page-title>

    <section class="ep-card dc-list-card" aria-labelledby="liste">
        <div class="dc-head">
            <h2 class="ep-h3" id="liste">{{ trans_choice('portail.notifications.unread_count', $unreadCount) }}</h2>
            <nav class="ep-chips" aria-label="{{ __('portail.notifications.filters.label') }}">
                @foreach ($tabs as $key => $label)
                    @php($key = $key === '' ? null : $key)
                    <a href="{{ route('app.notifications', array_filter(['filtre' => $key])) }}" @class(['ep-chip', 'ep-chip--dark' => $key === $filter, 'ep-chip--tint' => $key !== $filter]) @if ($key === $filter) aria-current="true" @endif>{{ __('portail.notifications.filters.'.$label) }}</a>
                @endforeach
            </nav>
        </div>

        @if ($items->isNotEmpty())
            <ul class="nt-list">
                @foreach ($items as $item)
                    @php($notification = $item['notification'])
                    <li @class(['nt-item', 'nt-item--unread' => $notification->unread()])>
                        <span class="pt-ic" aria-hidden="true"><x-portail.icon :name="$item['icon']" /></span>
                        <div class="nt-text">
                            <p class="nt-meta"><span class="ep-label">{{ $item['label'] }}</span>@if ($notification->unread())<span class="nt-new">{{ __('portail.notifications.unread') }}</span>@endif<time class="ep-xs" datetime="{{ $notification->created_at?->toIso8601String() }}">{{ $notification->created_at ? BscScreen::moment($notification->created_at) : '' }}</time></p>
                            <h3 class="ep-h4">{{ $item['title'] }}</h3>
                            @if ($item['body'])<p class="ep-sm nt-body">{{ $item['body'] }}</p>@endif
                        </div>
                        <div class="nt-actions">
                            @if ($item['url'])
                                <a href="{{ route('app.notifications.open', $notification->id) }}" class="ep-pill ep-pill--line ep-pill--sm">{{ __('portail.notifications.open') }}<span class="sr-only"> : {{ $item['title'] }}</span></a>
                            @endif
                            @if ($notification->unread())
                                <form method="post" action="{{ route('app.notifications.read', $notification->id) }}" data-once>
                                    @csrf
                                    <button type="submit" class="nt-read">{{ __('portail.notifications.mark_read') }}<span class="sr-only"> : {{ $item['title'] }}</span></button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <x-portail.pagination :paginator="$list" :label="__('portail.notifications.pages')" />
        @elseif ($filter === null)
            <x-portail.empty-state icon="bell" :title="__('portail.notifications.empty_unread')" :text="__('portail.notifications.empty_unread_text')">
                <x-portail.pill variant="line" :href="route('app.notifications', ['filtre' => NotificationController::ALL])">{{ __('portail.notifications.filters.all') }}</x-portail.pill>
            </x-portail.empty-state>
        @else
            <x-portail.empty-state icon="bell" :title="__('portail.notifications.empty')" :text="__('portail.notifications.empty_text')" />
        @endif
    </section>
@endsection

{{--
    Fiche d'un convoi, dans le style d'App-Geolocalisation.dc.html : carte des tracés et panneau du convoi, puis suite à
    donner, historique du suivi. Les boutons suivent ConvoyAbilities ; chaque action refait ses contrôles.
--}}
@php
    use App\Enums\ConvoyEventType;
    use App\Enums\ConvoyStatus;
    use App\Http\Controllers\Portail\Support\BscScreen;
    use App\Http\Controllers\Portail\Support\ConvoyScreen;

    $status = $convoy->status;
    $config = [
        'mode' => 'show',
        'url' => route('app.convoys.positions', $convoy),
        'selected' => $convoy->uuid,
        'convoys' => [$convoy->uuid => $map],
        'labels' => [
            'noTracker' => __('portail.convoys.no_tracker'),
            'noPosition' => __('portail.convoys.no_position'),
            'convoy' => __('portail.convoys.map.convoy'),
            'vehicle' => __('portail.convoys.map.vehicle'),
        ],
    ];
@endphp
@extends('layouts.portail-app', ['active' => 'geo', 'title' => $convoy->reference])

@section('content')
    <div class="gv" x-data="portailConvoyMap(@js($config))">
        <x-portail.page-title :eyebrow="__('portail.services.geo_long')" :title="$convoy->reference" :text="ConvoyScreen::route($convoy)">
            <a href="{{ route('app.convoys.index') }}" class="ep-go">{{ __('portail.convoys.actions.back') }}</a>
        </x-portail.page-title>
        <x-portail.other-organization :file="$convoy" />

        @if ($share)
            <section class="ep-panel gv-share" aria-labelledby="lien-suivi" x-data="{ copied: false }">
                <h2 class="ep-h4" id="lien-suivi">{{ __('portail.convoys.share.title') }}</h2>
                <p class="ep-sm">{{ __('portail.convoys.share.text') }}</p>
                <label for="lien" class="ep-label">{{ __('portail.convoys.share.label') }}</label>
                <span class="gv-share-row">
                    <input id="lien" type="text" class="ep-in" value="{{ $share['url'] }}" readonly @focus="$el.select()" aria-describedby="lien-aide">
                    <button type="button" class="ep-pill ep-pill--dark ep-pill--sm" hidden :hidden="false" @click="navigator.clipboard?.writeText(@js($share['url'])).then(() => copied = true)">
                        <span x-show="!copied">{{ __('portail.convoys.actions.copy') }}</span><span x-show="copied" x-cloak>{{ __('portail.convoys.actions.copied') }}</span>
                    </button>
                </span>
                <p class="ep-xs" id="lien-aide">{{ __('portail.convoys.share.expires', ['date' => $share['expires']]) }} {{ __('portail.convoys.share.once') }}</p>
                <span class="sr-only" role="status" x-text="copied ? @js(__('portail.convoys.actions.copied')) : ''"></span>
            </section>
        @endif

        <section class="ep-panel dc-next" aria-labelledby="suite">
            <div class="dc-next-text">
                <x-portail.status-badge :status="$status" />
                <h2 class="ep-h3" id="suite">{{ __('portail.convoys.next.'.$status->value) }}</h2>
                @if ($can['can_depart'])<p class="ep-txt">{{ __('portail.convoys.planned_text') }}</p>@endif
                @if ($can['can_arrive'])<p class="ep-txt">{{ __('portail.convoys.arrive_text') }}</p>@endif
                @foreach ($blockers as $text)<p class="dc-blocked">{{ $text }}</p>@endforeach
            </div>
            <div class="dc-actions">
                @foreach (['depart' => $can['can_depart'], 'arrive' => $can['can_arrive']] as $action => $isAllowed)
                    @if ($isAllowed)
                        {{-- Confirmation sans JavaScript. --}}
                        <details class="du-confirm">
                            <summary class="ep-pill ep-pill--blue">{{ __('portail.convoys.actions.'.$action) }}</summary>
                            <form method="post" action="{{ route('app.convoys.'.$action, $convoy) }}" data-once>
                                @csrf
                                <p class="ep-sm">{{ __('portail.convoys.confirm.'.$action) }}</p>
                                <x-portail.pill type="submit" icon="arrow">{{ __('portail.convoys.actions.confirm_'.$action) }}</x-portail.pill>
                            </form>
                        </details>
                    @endif
                @endforeach
                @if ($can['can_share'])
                    <form method="post" action="{{ route('app.convoys.share', $convoy) }}" data-once>
                        @csrf
                        <x-portail.pill type="submit" icon="external">{{ __('portail.convoys.actions.share') }}</x-portail.pill>
                    </form>
                @endif
            </div>
        </section>

        @if ($convoy->isMoving())@include('portail.app.convoys.refresh')@endif

        <div class="gv-grid gv-grid--show">
            @include('portail.app.convoys.map')
            <aside class="ep-card gv-panel">
                <div class="gv-panel-body">
                    @include('portail.app.convoys.details')
                </div>
            </aside>
        </div>

        <div class="dc-columns">
            <section class="ep-card dc-main" aria-labelledby="historique">
                <h2 class="ep-h3" id="historique">{{ __('portail.convoys.events.title') }}</h2>
                <ol class="dc-history">
                    @foreach ($events as $event)
                        <li>
                            <b>{{ $event->type->label() }}@if ($event->checkpoint) · {{ $event->checkpoint->name }}@endif</b>
                            <span class="ep-xs">{{ $event->occurred_at ? BscScreen::moment($event->occurred_at) : '' }}@if ($event->type === ConvoyEventType::LongStop && isset($event->data['minutes'])) · {{ __('portail.convoys.events.minutes', ['count' => $event->data['minutes']]) }}@endif @if ($event->type === ConvoyEventType::Arrived && isset($event->data['by'])) · {{ __('portail.convoys.events.by_'.($event->data['by'] === 'shipper' ? 'shipper' : 'system')) }}@endif</span>
                        </li>
                    @endforeach
                    <li>
                        <b>{{ __('portail.convoys.created') }}</b>
                        <span class="ep-xs">{{ BscScreen::moment($convoy->created_at) }}</span>
                    </li>
                </ol>
                @if ($events->isEmpty())<p class="ep-sm">{{ __('portail.convoys.events.empty') }}</p>@endif
            </section>

            <div class="dc-aside">
                @if ($can['can_cancel'])
                    {{-- Confirmation sans JavaScript. --}}
                    <details class="dc-cancel">
                        <summary>{{ __('portail.convoys.actions.cancel') }}</summary>
                        <form method="post" action="{{ route('app.convoys.cancel', $convoy) }}" data-once>
                            @csrf
                            <p class="ep-sm">{{ __('portail.convoys.confirm.cancel') }}</p>
                            <x-portail.pill variant="line" type="submit" small>{{ __('portail.convoys.actions.confirm_cancel') }}</x-portail.pill>
                        </form>
                    </details>
                @endif
                <div class="ep-dark">
                    <h2 class="ep-num-label">{{ __('portail.nav.help') }}</h2>
                    <p class="ep-sm">{{ __('portail.convoys.help_text') }}</p>
                    <a href="{{ route('services.show', 'geolocalisation') }}" class="ep-go">{{ __('portail.convoys.sheet') }}</a>
                    <a href="{{ route('help') }}" class="ep-go">{{ __('portail.help.contact') }}</a>
                </div>
            </div>
        </div>
    </div>
@endsection

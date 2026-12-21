{{--
    App-Geolocalisation.dc.html : liste des convois, carte (Leaflet) et panneau du convoi choisi, puis chiffres et liste
    complète. Les positions sont actualisées toutes les 30 secondes (portailConvoyMap, resources/js/portail.js) ; la
    liste des véhicules du panneau donne les mêmes positions en texte.
--}}
@php
    use App\Http\Controllers\Portail\Support\BscScreen;
    use App\Http\Controllers\Portail\Support\ConvoyScreen;
    use App\Support\DisplayDate;

    $selected = $convoys->first();
    $config = [
        'mode' => 'index',
        'url' => route('app.convoys.latest'),
        'selected' => $selected?->uuid,
        'convoys' => $maps,
        'labels' => [
            'noTracker' => __('portail.convoys.no_tracker'),
            'noPosition' => __('portail.convoys.no_position'),
            'convoy' => __('portail.convoys.map.convoy'),
            'vehicle' => __('portail.convoys.map.vehicle'),
        ],
    ];
@endphp
@extends('layouts.portail-app', ['active' => 'geo', 'title' => __('portail.services.geo_long')])

@section('content')
    <div class="gv" x-data="portailConvoyMap(@js($config))">
        <div class="pagetitle">
            <div>
                <span class="mx-eyebrow">{{ __('portail.footer.online') }}</span>
                <h1 class="ep-h2 gv-title">{{ __('portail.services.geo_long') }}</h1>
            </div>
            <span class="gv-tools">
                @if ($convoys->isNotEmpty())
                    <span class="st st--ok" x-text="updated">{{ __('portail.convoys.updated', ['time' => BscScreen::time(now())]) }}</span>
                @endif
                <a href="{{ route('app.convoys.vehicles') }}" class="ep-pill ep-pill--line ep-pill--sm">{{ __('portail.convoys.actions.vehicles') }}</a>
                @can('submit', $organization)
                    <x-portail.pill :href="route('app.convoys.create')" icon="plus" small>{{ __('portail.convoys.actions.new') }}</x-portail.pill>
                @endcan
            </span>
        </div>
        @include('portail.app.convoys.notice')

        @if ($convoys->isEmpty())
            <section class="ep-card">
                <x-portail.empty-state icon="geo" :title="__('portail.convoys.empty')" :text="__('portail.convoys.empty_text')">
                    <span class="ep-chips">
                        <x-portail.pill variant="line" :href="route('app.convoys.vehicles')">{{ __('portail.convoys.actions.vehicles') }}</x-portail.pill>
                        <x-portail.pill variant="line" :href="route('services.show', 'geolocalisation')">{{ __('portail.convoys.sheet') }}</x-portail.pill>
                    </span>
                </x-portail.empty-state>
            </section>
        @else
            @include('portail.app.convoys.refresh')

            <div class="gv-grid">
                <div class="gv-list" role="group" aria-labelledby="gv-mes-convois">
                    <span class="ep-label" id="gv-mes-convois">{{ __('portail.convoys.mine', ['count' => $convoys->count()]) }}</span>
                    @foreach ($convoys as $convoy)
                        @php($progress = $convoy->knownProgress())
                        <button type="button" @class(['cv', 'on' => $loop->first]) :class="{ on: selected === @js($convoy->uuid) }" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" :aria-pressed="(selected === @js($convoy->uuid)).toString()" @click="select(@js($convoy->uuid))">
                            <span class="cv-top"><b>{{ $convoy->reference }}</b><x-portail.status-badge :status="$convoy->status" /></span>
                            <span class="ep-xs">{{ ConvoyScreen::route($convoy) }} · {{ trans_choice('portail.convoys.trucks', $convoy->vehicles_count) }}</span>
                            @if ($progress !== null)
                                <span class="bar"><i style="width: {{ $progress }}%"></i></span><span class="sr-only">{{ __('portail.convoys.progress', ['percent' => $progress]) }}</span>
                            @else
                                <span class="ep-xs cv-muted">{{ __('portail.convoys.progress_unknown') }}</span>
                            @endif
                        </button>
                    @endforeach
                </div>

                @include('portail.app.convoys.map')

                <aside class="ep-card gv-panel">
                    @foreach ($convoys as $convoy)
                        @php($can = \App\Support\Convoy\ConvoyAbilities::for(auth()->user(), $convoy))
                        <div class="gv-panel-body" x-show="selected === @js($convoy->uuid)" @unless ($loop->first) x-cloak @endunless>
                            @include('portail.app.convoys.details', ['convoy' => $convoy, 'map' => $maps[$convoy->uuid], 'heading' => 'convoi-'.$convoy->uuid])
                            <span class="gv-actions">
                                @if ($can['can_share'])
                                    <form method="post" action="{{ route('app.convoys.share', $convoy) }}" data-once>
                                        @csrf
                                        <x-portail.pill type="submit" icon="external" small>{{ __('portail.convoys.actions.share') }}<span class="sr-only"> {{ $convoy->reference }}</span></x-portail.pill>
                                    </form>
                                @endif
                                <a href="{{ route('app.convoys.show', $convoy) }}" class="ep-pill ep-pill--line ep-pill--sm">{{ __('portail.convoys.actions.history') }}<span class="sr-only"> {{ $convoy->reference }}</span></a>
                            </span>
                        </div>
                    @endforeach
                </aside>
            </div>
        @endif

        <div class="ep-grid ep-g3">
            <x-portail.kpi :label="__('portail.convoys.kpi.geofence')" value="—" :note="__('portail.convoys.kpi.geofence_note')" />
            <x-portail.kpi :label="__('portail.convoys.kpi.long_stops')" :value="$longStops['count']" :note="$longStops['note']" />
            <x-portail.kpi :label="__('portail.convoys.kpi.distance')" value="—" :note="__('portail.convoys.kpi.distance_note')" />
        </div>

        @if ($list->total() > 0)
            <section class="ep-card dc-list-card" aria-labelledby="tous">
                <h2 class="ep-h3" id="tous">{{ __('portail.convoys.all') }}</h2>
                <x-portail.data-table min-width="720px" :caption="__('portail.convoys.all')" :columns="[__('portail.table.reference') => '16%', __('portail.table.route') => '34%', __('portail.convoys.fields.trucks') => '12%', __('portail.table.created') => '16%', __('portail.table.status') => '22%']">
                    @foreach ($list as $convoy)
                        <tr>
                            <td class="ref"><a href="{{ route('app.convoys.show', $convoy) }}">{{ $convoy->reference }}</a></td>
                            <td class="dc-name">{{ ConvoyScreen::route($convoy) }}</td>
                            <td>{{ $convoy->vehicles_count }}</td>
                            <td>{{ DisplayDate::format($convoy->created_at) }}</td>
                            <td><x-portail.status-badge :status="$convoy->status" /></td>
                        </tr>
                    @endforeach
                </x-portail.data-table>
                <x-portail.pagination :paginator="$list" :label="__('portail.convoys.pages')" />
            </section>
        @endif
    </div>
@endsection

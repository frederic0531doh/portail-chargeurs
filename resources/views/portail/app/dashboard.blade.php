{{-- App-TableauDeBord.dc.html. Données réelles de la structure active (DashboardController). --}}
@extends('layouts.portail-app', ['active' => 'dash', 'title' => __('portail.sidebar.dashboard')])

@php
    use App\Http\Controllers\Portail\Support\Catalog;
    use App\Support\DisplayDate;

    $status = $organization->verification_status;
    // Refus et suspension ont leur message ; toute autre structure non vérifiée attend l'OIC.
    $decision = __('portail.dashboard.notices')[$status->value] ?? null;
    $notice = $organization->isVerified() ? null : ($decision ?? __('portail.auth.organization_pending'));
    $missing = '[à fournir]';
@endphp

@section('content')
    <div class="db-head">
        <div>
            <span class="db-badges">
                <x-portail.status-badge :label="__('portail.dashboard.account.'.$status->value)" :color="$status->color()" />
                @if ($card)<x-portail.status-badge :label="__('portail.dashboard.card_status', ['status' => Str::lcfirst($card->status->label())])" :color="$card->status->color()" />@endif
            </span>
            <h1 class="ep-h2">{{ __('portail.app.hello', ['name' => Str::before(trim(auth()->user()->name), ' ')]) }}</h1>
            <p class="ep-sm">{{ __('portail.app.dashboard_text') }}</p>
        </div>
        @can('draft', $organization)
            <div class="db-actions">
                <x-portail.pill :href="route('app.bsc.create')" icon="plus">{{ __('portail.app.new_bsc') }}</x-portail.pill>
                <x-portail.pill :href="route('app.dut.create')" variant="line">{{ __('portail.app.new_dut') }}</x-portail.pill>
                <x-portail.pill :href="route('app.freight.index')" variant="line">{{ __('portail.dashboard.publish_offer') }}</x-portail.pill>
                <x-portail.pill :href="route('app.field.index', 'escorte')" variant="line">{{ __('portail.dashboard.request_escort') }}</x-portail.pill>
            </div>
        @endcan
    </div>

    @if (request()->boolean('verified'))
        <p class="flash flash--ok" role="status">{{ __('portail.auth.verified') }}</p>
    @endif

    {{-- Ce que la structure peut faire et ce qui l'attend : les droits viennent d'OrganizationPolicy. --}}
    @if ($notice)
        <div class="db-notice" role="status">
            <p class="ep-h4">{{ $notice }}</p>
            @if (filled($organization->rejection_reason))
                @can('view', $organization)<p class="db-reason">{{ __('portail.dashboard.reason', ['reason' => $organization->rejection_reason]) }}</p>@endcan
            @endif
            <p>{{ auth()->user()->can('draft', $organization) ? __('portail.dashboard.can_draft') : __('portail.dashboard.cannot_draft') }}</p>
            @if ($decision)
                <p><a href="{{ route('help') }}">{{ __('portail.help.contact') }}</a></p>
            @endif
        </div>
    @endif
    @if (auth()->user()->can('draft', $organization) && auth()->user()->cannot('resubmit', $organization))
        <p class="flash">{{ __('portail.dashboard.member_only') }}</p>
    @endif

    <div class="ep-grid ep-g4">
        @foreach ($kpis as $kpi)
            <x-portail.kpi :label="$kpi['label']" :value="$kpi['value']" :note="$kpi['note']" :href="$kpi['url']" />
        @endforeach
    </div>

    <div class="db-columns">
        <section class="ep-card db-files" aria-labelledby="dossiers">
            <div class="db-section-head">
                <h2 class="ep-h3" id="dossiers">{{ $query === '' ? __('portail.app.recent') : __('portail.app.results', ['query' => $query]) }}</h2>
                @if ($query !== '')
                    <x-portail.pill :href="route('app.dashboard')" variant="line" small>{{ __('portail.actions.clear_search') }}</x-portail.pill>
                @elseif ($files->isNotEmpty())
                    <a href="{{ route('app.bsc.index') }}" class="ep-go">{{ __('portail.actions.see_all') }} <x-portail.icon name="arrow" size="16" stroke="2" /></a>
                @endif
            </div>
            @if ($files->isNotEmpty())
                <x-portail.data-table :caption="__('portail.app.recent')" :columns="[__('portail.table.reference') => '20%', __('portail.table.service') => '14%', __('portail.table.subject') => '30%', __('portail.table.date') => '14%', __('portail.table.status') => '22%']">
                    @foreach ($files as $file)
                        <tr>
                            <td class="ref"><a href="{{ $file['url'] }}">{{ $file['reference'] }}<span class="sr-only">, {{ __('portail.dashboard.open_list', ['service' => $file['service']]) }}</span></a></td>
                            <td><span class="pt-sig">{{ $file['code'] }}</span></td>
                            <td class="db-subject">{{ $file['subject'] }}</td>
                            <td>{{ $file['date'] }}</td>
                            <td><x-portail.status-badge :status="$file['status']" /></td>
                        </tr>
                    @endforeach
                </x-portail.data-table>
                @if ($truncated)<p class="ep-sm" role="status">{{ __('portail.dashboard.truncated', ['count' => $files->count()]) }}</p>@endif
            @elseif ($query !== '')
                <div role="status"><x-portail.empty-state icon="search" :title="__('portail.app.no_result', ['query' => $query])" :text="__('portail.dashboard.no_result_text')" /></div>
            @else
                <x-portail.empty-state :title="__('portail.dashboard.empty')" :text="__('portail.dashboard.empty_text')">
                    @can('draft', $organization)<x-portail.pill :href="route('app.bsc.create')" icon="plus">{{ __('portail.app.new_bsc') }}</x-portail.pill>@endcan
                </x-portail.empty-state>
            @endif
        </section>

        <section class="ep-dark db-convoys" aria-labelledby="convois">
            <div class="db-section-head">
                <h2 class="ep-h3" id="convois">{{ __('portail.dashboard.kpi.convoys') }}</h2>
                @if ($live)<span class="db-live"><span class="mx-pulse"></span>{{ __('portail.dashboard.live') }}</span>@endif
            </div>
            @forelse ($convoys as $convoy)
                <div class="db-convoy">
                    <span><b>{{ implode(' · ', array_filter([$convoy['reference'], $convoy['trucks']])) }}</b><span>{{ $convoy['tag'] }}</span></span>
                    <span class="ep-xs">{{ implode(' · ', $convoy['notes']) }}</span>
                    @if ($convoy['progress'])<span class="bar" role="progressbar" aria-label="{{ __('portail.dashboard.progress', ['reference' => $convoy['reference']]) }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $convoy['progress'] }}"><i style="width: {{ $convoy['progress'] }}%"></i></span>@endif
                </div>
            @empty
                <div class="db-convoy">
                    <p class="ep-h4">{{ __('portail.dashboard.no_convoy') }}</p>
                    <p class="ep-sm">{{ __('portail.dashboard.no_convoy_text') }}</p>
                </div>
            @endforelse
            @if ($otherConvoys > 0)<p class="ep-xs">{{ trans_choice('portail.dashboard.other_convoys', $otherConvoys) }}</p>@endif
            <x-portail.pill :href="route('app.convoys.index')" variant="white" icon="arrow" class="db-map">{{ __('portail.dashboard.open_map') }}</x-portail.pill>
        </section>
    </div>

    @if ($services->isNotEmpty())
        <section class="db-services" aria-labelledby="services">
            <h2 class="ep-h3" id="services">{{ __('portail.dashboard.all_services') }}</h2>
            <div class="ep-grid">
                @php($names = [...Catalog::NAMES, 'observatoire' => 'otl'])
                @foreach ($services as $service)
                    <a href="{{ Catalog::spaceUrl($service) ?? route('services.show', $service) }}" class="svc"><span class="pt-ic"><x-portail.icon :name="$service->icon" /></span>@isset($names[$service->slug]){{ __('portail.services.'.$names[$service->slug]) }}@else<x-portail.translated :model="$service" field="title" />@endisset</a>
                @endforeach
            </div>
        </section>
    @endif

    <div class="ep-grid ep-g3">
        <a href="{{ route('app.card') }}" class="ep-card hov db-card">
            <span class="ep-num-label">{{ __('portail.services.carte') }}</span>
            <span class="ep-h4">{{ $card ? __('portail.dashboard.card_line', ['number' => $card->number ?? $missing, 'date' => DisplayDate::format($card->expires_at) ?? $missing]) : __('portail.dashboard.card_none') }}</span>
            <span class="ep-sm">{{ __('portail.dashboard.card_text') }}</span>
            <span class="ep-go">{{ __('portail.dashboard.card_link') }} <x-portail.icon name="arrow" size="16" stroke="2" /></span>
        </a>
        <a href="{{ route('app.seminars.index') }}" class="ep-card hov db-card">
            <span class="ep-num-label">{{ __('portail.services.form_long') }}</span>
            @if ($seminar)
                <x-portail.translated :model="$seminar" field="title" class="ep-h4" />
                <span class="ep-sm">{{ DisplayDate::format($seminar->starts_at) ?? $missing }} · {{ $seminar->city ?? $missing }}</span>
            @else
                <span class="ep-h4">{{ __('portail.dashboard.seminar_none') }}</span>
            @endif
            <span class="ep-sm">{{ __('portail.dashboard.seminar_text') }}</span>
            <span class="ep-go">{{ __('portail.dashboard.seminar_link') }} <x-portail.icon name="arrow" size="16" stroke="2" /></span>
        </a>
        <a href="{{ route('app.card') }}#sysanev" class="ep-card hov db-card">
            <span class="ep-num-label">{{ __('portail.dashboard.simulate') }}</span>
            <span class="ep-h4">{{ __('portail.dashboard.simulate_title') }}</span>
            @if ($publication)
                <span class="ep-sm">{{ __('portail.dashboard.publication') }} <x-portail.translated :model="$publication" field="title" /> ({{ DisplayDate::format($publication->published_at) }}).</span>
            @else
                <span class="ep-sm">{{ __('portail.dashboard.simulate_text') }}</span>
            @endif
            <span class="ep-go">{{ __('portail.dashboard.simulate_link') }} <x-portail.icon name="arrow" size="16" stroke="2" /></span>
        </a>
    </div>
@endsection

{{-- PROVISOIRE : écran à intégrer d'après App-TableauDeBord.dc.html (/portail-page "Tableau de bord"). --}}
@extends('layouts.portail-app', ['active' => 'dash', 'title' => __('portail.sidebar.dashboard')])

@section('content')
    <x-portail.page-title demo :title="__('portail.app.hello', ['name' => Str::before(auth()->user()->name, ' ')])" :text="__('portail.app.dashboard_text')">
        <x-portail.pill :href="route('app.bsc.create')" icon="plus">{{ __('portail.app.new_bsc') }}</x-portail.pill>
    </x-portail.page-title>
    @if (request()->boolean('verified'))
        <p class="flash flash--ok" role="status">{{ __('portail.auth.verified') }}</p>
    @endif
    @if (auth()->user()->currentOrganization()?->verification_status === \App\Enums\VerificationStatus::Pending)
        <p class="flash flash--wait" role="status">{{ __('portail.auth.organization_pending') }}</p>
    @endif
    <x-portail.draft-notice />

    <div class="ep-grid ep-g4">
        @foreach ($kpis as $kpi)
            <x-portail.kpi :label="$kpi['label']" :value="$kpi['value']" :note="$kpi['note']" :href="route($kpi['route'])" lang="fr" />
        @endforeach
    </div>

    <section class="ep-card" style="padding: 24px; gap: 14px">
        <h2 class="ep-h3">{{ $query === '' ? __('portail.app.recent') : __('portail.app.results', ['query' => $query]) }}</h2>
        @if ($files->isEmpty())
            <x-portail.empty-state icon="search" :title="__('portail.app.no_result', ['query' => $query])">
                <x-portail.pill :href="route('app.dashboard')" variant="line" small>{{ __('portail.actions.clear_search') }}</x-portail.pill>
            </x-portail.empty-state>
        @else
            <x-portail.data-table :caption="__('portail.app.recent')" :columns="[__('portail.table.reference') => '20%', __('portail.table.service') => '14%', __('portail.table.subject') => '30%', __('portail.table.date') => '14%', __('portail.table.status') => '22%']">
                @foreach ($files as $file)
                    <tr lang="fr"><td class="ref">{{ $file['reference'] }}</td><td><span class="pt-sig">{{ $file['code'] }}</span></td><td>{{ $file['subject'] }}</td><td>{{ $file['date'] }}</td><td><x-portail.status-badge :label="$file['label']" :color="$file['color']" /></td></tr>
                @endforeach
            </x-portail.data-table>
        @endif
    </section>
@endsection

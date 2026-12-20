{{-- App-Documents.dc.html, onglet DUT : « Mes documents ». Le formulaire est dans dut-form. --}}
@php
    use App\Http\Controllers\Portail\App\DutController;
    use App\Http\Controllers\Portail\Support\DutScreen;
    use App\Support\DisplayDate;

    $filters = [null, ...array_keys(DutController::FILTERS)];
    $isFiltered = $filter !== null || $search !== '';
@endphp
@extends('layouts.portail-app', ['active' => 'dut', 'title' => __('portail.services.dut')])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.footer.online')" :title="__('portail.app.documents')">@include('portail.app.documents.tabs', ['doc' => 'dut'])</x-portail.page-title>
    <x-portail.organization-notice :organization="$organization" />

    <section class="ep-card dc-list-card" aria-labelledby="liste">
        <div class="dc-head">
            <h2 class="ep-h3" id="liste">{{ __('portail.app.my_documents') }}</h2>
            @can('draft', $organization)
                <x-portail.pill :href="route('app.dut.create')" icon="plus">{{ __('portail.app.new_dut') }}</x-portail.pill>
            @endcan
        </div>
        <div class="dc-head">
            <nav class="ep-chips" aria-label="{{ __('portail.bsc.filters.label') }}">
                @foreach ($filters as $key)
                    <a href="{{ route('app.dut.index', array_filter(['statut' => $key, 'recherche' => $search], filled(...))) }}" @class(['ep-chip', 'ep-chip--dark' => $key === $filter, 'ep-chip--tint' => $key !== $filter]) @if ($key === $filter) aria-current="true" @endif>{{ __('portail.dut.filters.'.($key ?? 'all')) }}</a>
                @endforeach
            </nav>
            <form role="search" method="get" action="{{ route('app.dut.index') }}" class="dc-search">
                @if ($filter !== null)<input type="hidden" name="statut" value="{{ $filter }}">@endif
                <label for="recherche" class="sr-only">{{ __('portail.dut.search') }}</label>
                <input id="recherche" name="recherche" type="search" class="ep-in" maxlength="100" value="{{ $search }}" placeholder="{{ __('portail.dut.search_placeholder') }}">
                <x-portail.pill variant="line" type="submit">{{ __('portail.home.search_submit') }}</x-portail.pill>
            </form>
        </div>

        @if ($list->isNotEmpty())
            @if ($isFiltered)<p class="ep-sm" role="status">{{ trans_choice('portail.dut.found', $list->total()) }}</p>@endif
            <x-portail.data-table min-width="760px" :caption="__('portail.app.my_documents')" :columns="[__('portail.table.reference') => '19%', __('portail.table.type') => '9%', __('portail.table.route') => '30%', __('portail.table.created') => '14%', __('portail.table.status') => '16%', __('portail.table.action') => '12%']">
                @foreach ($list as $dut)
                    @php([$label, $url] = $screen->action(auth()->user(), $dut))
                    <tr>
                        <td class="ref"><a href="{{ route('app.dut.show', $dut) }}">{{ $dut->reference }}</a></td>
                        <td><span class="pt-sig">DUT</span></td>
                        <td class="dc-name">{{ DutScreen::route($dut) ?? __('portail.bsc.no_route') }}@if (filled($dut->tractor_plate))<br><span class="ep-xs">{{ $dut->tractor_plate }}</span>@endif</td>
                        <td>{{ DisplayDate::format($dut->created_at) }}</td>
                        <td><x-portail.status-badge :status="$dut->status" /></td>
                        <td><a href="{{ $url }}">{{ $label }}<span class="sr-only"> {{ $dut->reference }}</span></a></td>
                    </tr>
                @endforeach
            </x-portail.data-table>
            <x-portail.pagination :paginator="$list" :label="__('portail.dut.pages')" />
        @elseif ($isFiltered)
            <div role="status">
                <x-portail.empty-state icon="search" :title="__('portail.dut.no_result')" :text="__('portail.bsc.no_result_text')">
                    <x-portail.pill variant="line" :href="route('app.dut.index')">{{ __('portail.dut.actions.show_all') }}</x-portail.pill>
                </x-portail.empty-state>
            </div>
        @else
            <x-portail.empty-state icon="dut" :title="__('portail.dut.empty')" :text="__('portail.dut.empty_text')">
                <x-portail.pill variant="line" :href="route('services.show', 'dut')">{{ __('portail.dut.sheet') }}</x-portail.pill>
            </x-portail.empty-state>
        @endif
    </section>
@endsection

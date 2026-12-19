{{-- App-Documents.dc.html, onglet BSC : « Mes documents ». La demande elle-même est dans bsc-step. --}}
@php
    use App\Http\Controllers\Portail\App\BscController;
    use App\Http\Controllers\Portail\Support\BscScreen;
    use App\Support\DisplayDate;

    $filters = [null, ...array_keys(BscController::FILTERS)];
    $isFiltered = $filter !== null || $search !== '';
@endphp
@extends('layouts.portail-app', ['active' => 'bsc', 'title' => __('portail.services.bsc')])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.footer.online')" :title="__('portail.app.documents')">@include('portail.app.documents.tabs', ['doc' => 'bsc'])</x-portail.page-title>
    <x-portail.organization-notice :organization="$organization" />

    <section class="ep-card dc-list-card" aria-labelledby="liste">
        <div class="dc-head">
            <h2 class="ep-h3" id="liste">{{ __('portail.app.my_documents') }}</h2>
            @can('draft', $organization)
                <x-portail.pill :href="route('app.bsc.create')" icon="plus">{{ __('portail.app.new_bsc') }}</x-portail.pill>
            @endcan
        </div>
        <div class="dc-head">
            <nav class="ep-chips" aria-label="{{ __('portail.bsc.filters.label') }}">
                @foreach ($filters as $key)
                    <a href="{{ route('app.bsc.index', array_filter(['statut' => $key, 'recherche' => $search])) }}" @class(['ep-chip', 'ep-chip--dark' => $key === $filter, 'ep-chip--tint' => $key !== $filter]) @if ($key === $filter) aria-current="true" @endif>{{ __('portail.bsc.filters.'.($key ?? 'all')) }}</a>
                @endforeach
            </nav>
            <form role="search" method="get" action="{{ route('app.bsc.index') }}" class="dc-search">
                @if ($filter !== null)<input type="hidden" name="statut" value="{{ $filter }}">@endif
                <label for="recherche" class="sr-only">{{ __('portail.bsc.search') }}</label>
                <input id="recherche" name="recherche" type="search" class="ep-in" maxlength="100" value="{{ $search }}" placeholder="{{ __('portail.bsc.search_placeholder') }}">
                <x-portail.pill variant="line" type="submit">{{ __('portail.home.search_submit') }}</x-portail.pill>
            </form>
        </div>

        @if ($list->isNotEmpty())
            @if ($isFiltered)<p class="ep-sm" role="status">{{ trans_choice('portail.bsc.found', $list->total()) }}</p>@endif
            <x-portail.data-table min-width="760px" :caption="__('portail.app.my_documents')" :columns="[__('portail.table.reference') => '19%', __('portail.table.type') => '9%', __('portail.table.route') => '30%', __('portail.table.created') => '14%', __('portail.table.status') => '16%', __('portail.table.action') => '12%']">
                @foreach ($list as $bsc)
                    @php([$label, $url] = $screen->action(auth()->user(), $bsc))
                    <tr>
                        <td class="ref"><a href="{{ route('app.bsc.show', $bsc) }}">{{ $bsc->reference }}</a></td>
                        <td><span class="pt-sig">BSC</span></td>
                        <td>{{ BscScreen::route($bsc) ?? __('portail.bsc.no_route') }}</td>
                        <td>{{ DisplayDate::format($bsc->created_at) }}</td>
                        <td><x-portail.status-badge :status="$bsc->status" /></td>
                        <td><a href="{{ $url }}">{{ $label }}<span class="sr-only"> {{ $bsc->reference }}</span></a></td>
                    </tr>
                @endforeach
            </x-portail.data-table>
            <x-portail.pagination :paginator="$list" :label="__('portail.bsc.pages')" />
        @elseif ($isFiltered)
            <div role="status">
                <x-portail.empty-state icon="search" :title="__('portail.bsc.no_result')" :text="__('portail.bsc.no_result_text')">
                    <x-portail.pill variant="line" :href="route('app.bsc.index')">{{ __('portail.bsc.actions.show_all') }}</x-portail.pill>
                </x-portail.empty-state>
            </div>
        @else
            <x-portail.empty-state icon="bsc" :title="__('portail.bsc.empty')" :text="__('portail.bsc.empty_text')">
                <x-portail.pill variant="line" :href="route('services.show', 'bsc')">{{ __('portail.bsc.sheet') }}</x-portail.pill>
            </x-portail.empty-state>
        @endif
    </section>
@endsection

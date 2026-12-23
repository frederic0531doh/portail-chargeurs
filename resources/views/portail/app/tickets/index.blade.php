{{-- Assistance : tickets de la structure active. Sans source dans la maquette : déclinée de la liste « Mes documents ». --}}
@php
    use App\Http\Controllers\Portail\Support\BscScreen;
    use App\Http\Controllers\Portail\Support\TicketScreen;

    $filters = [null, ...array_keys(TicketScreen::FILTERS)];
    $isFiltered = $filter !== null || $search !== '';
    $canCreate = auth()->user()->can('create', [\App\Models\Ticket::class, $organization]);
@endphp
@extends('layouts.portail-app', ['active' => 'tickets', 'title' => __('portail.app.tickets')])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.tickets.eyebrow')" :title="__('portail.app.tickets')" :text="__('portail.tickets.lead')">
        @if ($canCreate)<x-portail.pill :href="route('app.tickets.create')" icon="plus">{{ __('portail.tickets.new') }}</x-portail.pill>@endif
    </x-portail.page-title>

    <section class="ep-card dc-list-card" aria-labelledby="liste">
        <div class="dc-head">
            <h2 class="ep-h3" id="liste">{{ __('portail.tickets.list') }}</h2>
        </div>
        <div class="dc-head">
            <nav class="ep-chips" aria-label="{{ __('portail.tickets.filters.label') }}">
                @foreach ($filters as $key)
                    <a href="{{ route('app.tickets.index', array_filter(['statut' => $key, 'recherche' => $search])) }}" @class(['ep-chip', 'ep-chip--dark' => $key === $filter, 'ep-chip--tint' => $key !== $filter]) @if ($key === $filter) aria-current="true" @endif>{{ __('portail.tickets.filters.'.($key === null ? 'all' : TicketScreen::LABELS[$key])) }}</a>
                @endforeach
            </nav>
            <form role="search" method="get" action="{{ route('app.tickets.index') }}" class="dc-search">
                @if ($filter !== null)<input type="hidden" name="statut" value="{{ $filter }}">@endif
                <label for="recherche" class="sr-only">{{ __('portail.tickets.search') }}</label>
                <input id="recherche" name="recherche" type="search" class="ep-in" maxlength="100" value="{{ $search }}" placeholder="{{ __('portail.tickets.search_placeholder') }}">
                <x-portail.pill variant="line" type="submit">{{ __('portail.home.search_submit') }}</x-portail.pill>
            </form>
        </div>

        @if ($list->isNotEmpty())
            @if ($isFiltered)<p class="ep-sm" role="status">{{ trans_choice('portail.tickets.found', $list->total()) }}</p>@endif
            <x-portail.data-table min-width="760px" :caption="__('portail.tickets.list')" :columns="[__('portail.table.reference') => '17%', __('portail.tickets.columns.subject') => '33%', __('portail.tickets.columns.service') => '18%', __('portail.table.status') => '13%', __('portail.tickets.columns.activity') => '19%']">
                @foreach ($list as $ticket)
                    <tr>
                        <td class="ref"><a href="{{ route('app.tickets.show', $ticket) }}">{{ $ticket->reference }}</a></td>
                        <td class="tk-subject">{{ $ticket->subject }}</td>
                        <td>@if ($ticket->service)<x-portail.translated :model="$ticket->service" field="title" />@else{{ __('portail.tickets.no_service') }}@endif</td>
                        <td><x-portail.status-badge :status="$ticket->status" /></td>
                        <td><time datetime="{{ $ticket->updated_at?->toIso8601String() }}">{{ $ticket->updated_at ? BscScreen::moment($ticket->updated_at) : '—' }}</time></td>
                    </tr>
                @endforeach
            </x-portail.data-table>
            <x-portail.pagination :paginator="$list" :label="__('portail.tickets.pages')" />
        @elseif ($isFiltered)
            <div role="status">
                <x-portail.empty-state icon="search" :title="__('portail.tickets.no_result')" :text="__('portail.tickets.no_result_text')">
                    <x-portail.pill variant="line" :href="route('app.tickets.index')">{{ __('portail.tickets.show_all') }}</x-portail.pill>
                </x-portail.empty-state>
            </div>
        @else
            <x-portail.empty-state icon="ticket" :title="__('portail.tickets.empty')" :text="__('portail.tickets.empty_text')">
                @if ($canCreate)<x-portail.pill :href="route('app.tickets.create')" icon="plus">{{ __('portail.tickets.new') }}</x-portail.pill>@endif
            </x-portail.empty-state>
        @endif
    </section>
@endsection

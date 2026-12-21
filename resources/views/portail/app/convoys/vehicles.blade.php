{{-- Véhicules de la structure (sans source dans la maquette : style de l'espace chargeur). Ajout : OrganizationPolicy::manageFleet. --}}
@php
    use App\Enums\VerificationStatus;

    $canAdd = auth()->user()->can('manageFleet', $organization);
@endphp
@extends('layouts.portail-app', ['active' => 'geo', 'title' => __('portail.convoys.fleet.title')])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.services.geo_long')" :title="__('portail.convoys.fleet.title')" :text="__('portail.convoys.fleet.text')">
        <a href="{{ route('app.convoys.index') }}" class="ep-go">{{ __('portail.convoys.actions.back') }}</a>
    </x-portail.page-title>

    <div class="dc-columns">
        <section class="ep-card dc-main dc-list-card" aria-labelledby="liste">
            <h2 class="ep-h3" id="liste">{{ __('portail.convoys.fleet.title') }}</h2>
            @if ($list->isNotEmpty())
                <x-portail.data-table min-width="620px" :caption="__('portail.convoys.fleet.title')" :columns="[__('portail.convoys.fleet.plate') => '26%', __('portail.convoys.fleet.type') => '26%', __('portail.convoys.fleet.tracker') => '22%', __('portail.convoys.fleet.convoy') => '26%']">
                    @foreach ($list as $vehicle)
                        @php($convoy = $vehicle->activeConvoys->first())
                        <tr>
                            <td class="ref">{{ $vehicle->plate }}</td>
                            <td>{{ $vehicle->type?->label() ?? __('portail.convoys.fleet.type_none') }}</td>
                            <td>{{ $vehicle->isTracked() ? __('portail.convoys.fleet.tracker_yes') : __('portail.convoys.fleet.tracker_no') }}</td>
                            <td>@if ($convoy)<a href="{{ route('app.convoys.show', $convoy->uuid) }}">{{ $convoy->reference }}</a> · {{ $convoy->status->label() }}@else — @endif</td>
                        </tr>
                    @endforeach
                </x-portail.data-table>
                <x-portail.pagination :paginator="$list" :label="__('portail.convoys.fleet.pages')" />
            @else
                <x-portail.empty-state icon="geo" :title="__('portail.convoys.fleet.empty')" :text="__('portail.convoys.fleet.empty_text')" />
            @endif
            <p class="ep-xs">{{ __('portail.convoys.fleet.tracker_help') }}</p>
        </section>

        <div class="dc-aside">
            @if ($canAdd)
                <section class="ep-card" aria-labelledby="ajout">
                    <h2 class="ep-h4" id="ajout">{{ __('portail.convoys.fleet.add') }}</h2>
                    <form method="post" action="{{ route('app.convoys.vehicles.store') }}" class="dc-form" novalidate data-once>
                        @csrf
                        <x-portail.creation-fields />
                        <x-portail.field name="plate" :label="__('portail.convoys.fleet.plate')" :help="__('portail.convoys.fleet.plate_help')" required maxlength="20" autocomplete="off" autocapitalize="characters" />
                        <x-portail.field name="type" type="select" :label="__('portail.convoys.fleet.type')" :options="$types" />
                        <x-portail.pill type="submit" icon="plus" small>{{ __('portail.convoys.fleet.submit') }}</x-portail.pill>
                    </form>
                </section>
            @else
                <p class="flash" role="status">{{ __('portail.convoys.fleet.'.($organization->verification_status === VerificationStatus::Suspended ? 'suspended' : 'blocked')) }}</p>
            @endif
        </div>
    </div>
@endsection

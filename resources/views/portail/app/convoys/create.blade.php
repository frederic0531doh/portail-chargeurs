{{--
    Nouveau convoi (sans source dans la maquette : mêmes éléments que le formulaire du DUT). Les véhicules proposés et
    leurs DUT viennent de ConvoyScreen::vehicleChoices() ; CreateConvoy refait tous les contrôles. Une erreur
    `vehicles.N` concerne le N-ième véhicule coché.
--}}
@php
    $checked = array_values(array_filter((array) old('vehicules', []), is_string(...)));
    $max = (int) config('portail.convoys.max_vehicles');
@endphp
@extends('layouts.portail-app', ['active' => 'geo', 'title' => __('portail.convoys.form.title')])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.services.geo_long')" :title="__('portail.convoys.form.title')" :text="__('portail.convoys.form.text')">
        <a href="{{ route('app.convoys.index') }}" class="ep-go">{{ __('portail.convoys.actions.back') }}</a>
    </x-portail.page-title>

    <section class="ep-card du-card" aria-labelledby="titre-convoi">
        <form method="post" action="{{ route('app.convoys.store') }}" class="dc-form" novalidate data-once>
            @csrf
            <x-portail.creation-fields />

            @if ($errors->any())
                <p class="flash flash--error" role="alert">{{ __('portail.bsc.errors.summary') }}</p>
            @endif

            <h2 class="ep-h3" id="titre-convoi">{{ __('portail.convoys.form.route') }}</h2>
            <div class="ep-form du-form">
                <x-portail.field name="origin" :label="__('portail.convoys.fields.origin')" required maxlength="255" />
                <x-portail.field name="destination" :label="__('portail.convoys.fields.destination')" required maxlength="255" />
                <x-portail.field name="eta" type="date" :label="__('portail.convoys.fields.eta_date')" :help="__('portail.convoys.form.eta_help')" />
                <x-portail.field name="eta_time" type="time" :label="__('portail.convoys.fields.eta_time')" />
                <x-portail.field name="destination_checkpoint_uuid" type="select" :label="__('portail.convoys.fields.zone')" :options="$zones" :help="__('portail.convoys.form.zone_help')" full />
            </div>

            <fieldset class="plain gv-fieldset" aria-describedby="vehicules-aide">
                <legend class="ep-h3">{{ __('portail.convoys.form.vehicles') }}</legend>
                <p class="ep-xs" id="vehicules-aide">{{ __('portail.convoys.form.vehicles_help', ['max' => $max]) }} {{ __('portail.convoys.form.dut_help') }}</p>
                @error('vehicles')<p class="ep-err" role="alert">{{ $message }}</p>@enderror

                @if ($choices->isEmpty())
                    <x-portail.empty-state icon="geo" :title="__('portail.convoys.form.no_vehicle')" :text="__('portail.convoys.form.no_vehicle_text')">
                        <x-portail.pill variant="line" :href="route('app.convoys.vehicles')">{{ __('portail.convoys.actions.vehicles') }}</x-portail.pill>
                    </x-portail.empty-state>
                @else
                    <ul class="gv-choices">
                        @foreach ($choices as ['vehicle' => $vehicle, 'duts' => $duts])
                            @php
                                $position = array_search($vehicle->uuid, $checked, true);
                                $vehicleError = $position === false ? null : $errors->first("vehicles.{$position}.vehicle_uuid");
                                $dutError = $position === false ? null : $errors->first("vehicles.{$position}.dut_uuid");
                                $id = 'v-'.$vehicle->uuid;
                            @endphp
                            <li @class(['gv-choice', 'err' => $vehicleError || $dutError])>
                                <span class="gv-check">
                                    <input type="checkbox" id="{{ $id }}" name="vehicules[]" value="{{ $vehicle->uuid }}" @checked($position !== false) @if ($vehicleError) aria-invalid="true" aria-describedby="{{ $id }}-erreur" @endif>
                                    <label for="{{ $id }}"><b>{{ $vehicle->plate }}</b><span class="sr-only"> — {{ __('portail.convoys.form.include', ['plate' => $vehicle->plate]) }}</span>
                                        <span class="ep-xs">{{ $vehicle->type?->label() ?? __('portail.convoys.fleet.type_none') }} · {{ $vehicle->isTracked() ? __('portail.convoys.form.tracked') : __('portail.convoys.form.untracked') }}</span>
                                    </label>
                                </span>
                                <span class="gv-dut">
                                    <label for="{{ $id }}-dut" class="ep-xs">{{ __('portail.convoys.form.dut', ['plate' => $vehicle->plate]) }}</label>
                                    <select id="{{ $id }}-dut" name="dut[{{ $vehicle->uuid }}]" class="ep-in" @disabled(count($duts) < 2) @if ($dutError) aria-invalid="true" aria-describedby="{{ $id }}-dut-erreur" @endif>
                                        @foreach ($duts as $value => $label)
                                            <option value="{{ $value }}" @selected((string) old('dut.'.$vehicle->uuid) === (string) $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </span>
                                @if ($vehicleError)<p class="ep-err" id="{{ $id }}-erreur">{{ $vehicleError }}</p>@endif
                                @if ($dutError)<p class="ep-err" id="{{ $id }}-dut-erreur">{{ $dutError }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($canAddVehicle)
                    <a href="{{ route('app.convoys.vehicles') }}" class="ep-go">{{ __('portail.convoys.fleet.add') }}</a>
                @endif
            </fieldset>

            <div class="dc-nav">
                <x-portail.pill variant="line" :href="route('app.convoys.index')">{{ __('portail.convoys.actions.back') }}</x-portail.pill>
                <x-portail.pill type="submit" icon="arrow" :disabled="$choices->isEmpty()">{{ __('portail.convoys.actions.create') }}</x-portail.pill>
            </div>
        </form>
    </section>
@endsection

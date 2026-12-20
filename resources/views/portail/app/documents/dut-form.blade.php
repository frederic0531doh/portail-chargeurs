{{--
    App-Documents.dc.html, onglet DUT. `dut` n'existe pas encore en base sur /espace/dut/nouveau. « Émettre le DUT »
    enregistre, puis mène au récapitulatif (dut-review), où l'émission se confirme.
--}}
@php
    use App\Http\Controllers\Portail\Support\BscScreen;
    use App\Http\Controllers\Portail\Support\Figure;

    $isNew = ! $dut->exists;
    $departure = $dut->departure_at?->copy()->setTimezone(config('portail.timezone'));
    $time = $departure?->format('H:i');
@endphp
@extends('layouts.portail-app', ['active' => 'dut', 'title' => $isNew ? __('portail.app.new_dut') : $dut->reference])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.footer.online')" :title="__('portail.app.documents')">@include('portail.app.documents.tabs', ['doc' => 'dut'])</x-portail.page-title>

    @unless ($isNew)<x-portail.other-organization :file="$dut" />@endunless

    <section class="ep-card du-card" aria-labelledby="titre-dut">
        <div class="dc-head">
            <h2 class="ep-h3" id="titre-dut">{{ __('portail.dut.title') }}@unless ($isNew) · {{ $dut->reference }}@endunless</h2>
            <span class="ep-chips">
                <span class="st st--info">{{ __('portail.dut.tag') }}</span>
                <span class="st st--draft">{{ $isNew ? __('portail.dut.not_saved') : BscScreen::saved($dut) }}</span>
            </span>
        </div>

        <form method="post" action="{{ $isNew ? route('app.dut.store') : route('app.dut.update', $dut) }}" class="dc-form" novalidate data-once>
            @csrf
            @if ($isNew)
                <x-portail.creation-fields />
            @else
                @method('put')
            @endif

            @if ($errors->any())
                <p class="flash flash--error" role="alert">{{ __('portail.bsc.errors.summary') }}</p>
            @endif
            <p class="ep-xs">{{ __('portail.dut.required_note') }}</p>

            <div class="ep-form du-form">
                <x-portail.field name="carrier_name" :label="__('portail.dut.fields.carrier_name')" :value="$dut->carrier_name" :placeholder="__('portail.dut.help.carrier')" required maxlength="255" />
                <x-portail.field name="tractor_plate" :label="__('portail.dut.fields.tractor_plate')" :value="$dut->tractor_plate" required maxlength="20" autocomplete="off" autocapitalize="characters" />
                <x-portail.field name="trailer_plate" :label="__('portail.dut.fields.trailer_plate')" :value="$dut->trailer_plate" maxlength="20" autocomplete="off" autocapitalize="characters" />
                <x-portail.field name="driver_name" :label="__('portail.dut.fields.driver_name')" :value="$dut->driver_name" required maxlength="255" autocomplete="off" />
                <x-portail.field name="driver_phone" type="tel" :label="__('portail.dut.fields.driver_phone')" :value="$dut->driver_phone" maxlength="30" autocomplete="off" />
                <x-portail.field name="driver_license" :label="__('portail.dut.fields.driver_license')" :value="$dut->driver_license" maxlength="50" autocomplete="off" />
                <x-portail.field name="origin" :label="__('portail.dut.fields.origin')" :value="$dut->origin" required maxlength="255" />
                <x-portail.field name="destination" :label="__('portail.dut.fields.destination')" :value="$dut->destination" required maxlength="255" />
                {{-- Un texte de plusieurs lignes, saisi dans l'application mobile, tient sur une ligne ici. --}}
                <x-portail.field name="goods_description" :label="__('portail.dut.fields.goods_description')" :value="$dut->goods_description === null ? null : Str::squish($dut->goods_description)" required maxlength="2000" />
                <x-portail.field name="weight_kg" :label="__('portail.dut.fields.weight_kg')" :value="Figure::input($dut->weight_kg)" inputmode="decimal" autocomplete="off" />
                <x-portail.field name="departure_at" type="date" :label="__('portail.dut.fields.departure_at')" :value="$departure?->format('Y-m-d')" required />
                <x-portail.field name="departure_time" type="time" :label="__('portail.dut.fields.departure_time')" :value="$time === '00:00' ? null : $time" :help="__('portail.dut.help.time')" />
                <x-portail.field name="bsc_uuid" type="select" :label="__('portail.dut.fields.bsc_uuid')" :value="$dut->bscRequest?->uuid" :options="$bscOptions" :help="__('portail.dut.help.bsc')" full />
            </div>

            <div class="dc-nav">
                <x-portail.pill variant="line" :href="route('app.dut.index')">{{ __('portail.actions.back') }}</x-portail.pill>
                <span>
                    <x-portail.pill variant="line" type="submit" name="suite" value="brouillon">{{ __('portail.bsc.actions.save') }}</x-portail.pill>
                    <x-portail.pill type="submit" name="suite" value="verifier" icon="arrow">{{ __('portail.dut.actions.'.($canIssue ? 'issue' : 'check')) }}</x-portail.pill>
                </span>
            </div>
        </form>
    </section>
@endsection

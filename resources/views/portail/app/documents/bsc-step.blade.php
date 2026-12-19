{{-- PROVISOIRE : les 5 formulaires (brouillon enregistré à chaque étape) attendent l'action métier (TODO portail-api). --}}
@extends('layouts.portail-app', ['active' => 'bsc', 'title' => $document['reference']])

@section('content')
    <x-portail.page-title demo :eyebrow="__('portail.services.bsc')" :title="$document['reference']" />
    <x-portail.steps :steps="__('portail.bsc_steps')" :current="$step" :label="__('portail.app.bsc_steps')" />
    <div class="ep-card">
        <x-portail.empty-state icon="bsc" :title="__('portail.bsc_steps')[$step - 1]" :text="__('portail.draft_text')" />
        <div style="display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between">
            @if ($step > 1)<x-portail.pill variant="line" :href="route('app.bsc.step', [$document['uuid'], $step - 1])">{{ __('portail.actions.previous_step') }}</x-portail.pill>@endif
            @if ($step < 5)<x-portail.pill variant="line" :href="route('app.bsc.step', [$document['uuid'], $step + 1])" style="margin-left: auto">{{ __('portail.actions.next_step') }}</x-portail.pill>@endif
        </div>
    </div>
@endsection

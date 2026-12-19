{{-- PROVISOIRE : formulaire à intégrer d'après App-Documents.dc.html, avec l'action métier de création (TODO portail-api). --}}
@extends('layouts.portail-app', ['active' => $doc, 'title' => __('portail.app.new_'.$doc)])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.services.'.$doc)" :title="__('portail.app.new_'.$doc)" />
    @if ($doc === 'bsc')
        <x-portail.steps :steps="__('portail.bsc_steps')" :current="1" :label="__('portail.app.bsc_steps')" />
    @endif
    <div class="ep-card">
        <x-portail.empty-state :icon="$doc" :title="__('portail.app.form_soon')" :text="__('portail.draft_text')">
            <x-portail.pill :href="route('app.'.$doc.'.index')" variant="line">{{ __('portail.actions.back') }}</x-portail.pill>
        </x-portail.empty-state>
    </div>
@endsection

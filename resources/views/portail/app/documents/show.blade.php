{{-- PROVISOIRE : détail d'un BSC ou d'un DUT, sans source dans la maquette (à décliner dans le même style). --}}
@extends('layouts.portail-app', ['active' => $doc, 'title' => $document['reference']])

@section('content')
    <x-portail.page-title demo :eyebrow="__('portail.services.'.$doc)" :title="$document['reference']">
        <x-portail.status-badge :label="$document['label']" :color="$document['color']" lang="fr" />
    </x-portail.page-title>
    <x-portail.draft-notice />
    <div class="ep-card">
        <p class="ep-h4">{{ $document['route'] }}</p>
        <p class="ep-sm">{{ __('portail.table.created') }} <span lang="fr">{{ $document['date'] }}</span></p>
        <x-portail.pill :href="route('app.'.$doc.'.index')" variant="line" style="align-self: flex-start">{{ __('portail.actions.back') }}</x-portail.pill>
    </div>
@endsection

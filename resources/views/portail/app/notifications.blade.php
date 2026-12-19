{{-- PROVISOIRE : écran sans source dans la maquette, à décliner dans le même style (TODO portail-api : données). --}}
@extends('layouts.portail-app', ['active' => '', 'title' => __('portail.app.notifications')])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.app.account')" :title="__('portail.app.notifications')" />
    <div class="ep-card"><x-portail.empty-state icon="bell" :title="__('portail.app.soon')" :text="__('portail.app.soon_text')" /></div>
@endsection

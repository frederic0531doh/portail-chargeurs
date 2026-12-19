{{-- PROVISOIRE : le ticket invité attend l'action métier du module Assistance (TODO portail-api). --}}
@extends('layouts.portail-public', ['active' => 'Aide', 'title' => __('portail.nav.help')])

@section('content')
    <section class="ep-sec">
        <div class="ep-wrap">
            <x-portail.section-head level="1" :eyebrow="__('portail.help.eyebrow')" :title="__('portail.help.title')" :lead="__('portail.help.text')" />
            <x-portail.draft-notice>{{ __('portail.help.form_soon') }}</x-portail.draft-notice>
            <p class="ep-lead" style="margin-top: 24px"><x-portail.contact-link type="phone" :value="$contact['phone'] ?? null" /> · <x-portail.contact-link type="email" :value="$contact['email'] ?? null" /></p>
        </div>
    </section>
@endsection

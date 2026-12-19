{{-- PROVISOIRE : aperçu local. Ne jamais afficher « valide » sans contrôle du qr_token (TODO portail-api). --}}
@extends('layouts.portail-public', ['title' => __('portail.verify.'.$type)])

@section('content')
    <section class="ep-sec">
        <div class="ep-wrap">
            <x-portail.section-head level="1" :title="__('portail.verify.'.$type)" />
            <div class="ep-card">
                <span><x-portail.status-badge color="draft" :label="__('portail.verify.none')" /></span>
                <p class="ep-txt">{{ __('portail.verify.text') }}</p>
            </div>
        </div>
    </section>
@endsection

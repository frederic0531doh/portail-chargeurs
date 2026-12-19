{{-- Espace chargeur. Usage : @extends('layouts.portail-app', ['active' => 'bsc', 'title' => '…']) puis @section('content'). --}}
@extends('layouts.portail-base')

@section('body')
    <div class="ap">
        <aside class="ap-side"><x-portail.sidebar :active="$active ?? null" /></aside>
        <div class="ap-main">
            <x-portail.topbar />
            <main id="contenu" tabindex="-1" style="display: flex; flex-direction: column; gap: 22px">
                <x-portail.flash />
                @yield('content')
            </main>
        </div>
    </div>
@endsection

{{-- Espace invité. Usage : @extends('layouts.portail-public', ['active' => 'Services', 'title' => '…']) puis @section('content'). --}}
@extends('layouts.portail-base')

@section('body')
    <x-portail.header :active="$active ?? null" />
    <main id="contenu" tabindex="-1">
        <x-portail.flash wrap />
        @yield('content')
    </main>
    <x-portail.footer />
@endsection

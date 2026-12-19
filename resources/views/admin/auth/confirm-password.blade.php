@extends('admin.auth.layout', ['title' => 'Confirmez votre mot de passe', 'text' => 'Cette étape protège les réglages de sécurité de votre compte.'])

@section('form')
    <form method="post" action="{{ route('password.confirm.store') }}" class="flex flex-col gap-4" data-once>
        @csrf
        <x-admin.form-field name="password" type="password" label="Mot de passe" autocomplete="current-password" required autofocus />
        <button class="btn btn-accent mt-2">Continuer</button>
    </form>
    @include('admin.auth.logout')
@endsection

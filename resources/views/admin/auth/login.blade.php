@extends('admin.auth.layout', ['title' => 'Connexion des agents', 'text' => 'Espace réservé aux agents de l’OIC.'])

@section('form')
    <form method="post" action="{{ route('admin.login.store') }}" class="flex flex-col gap-4" data-once>
        @csrf
        <x-admin.form-field name="email" type="email" label="Adresse e-mail" autocomplete="username" required autofocus />
        <x-admin.form-field name="password" type="password" label="Mot de passe" autocomplete="current-password" required />
        <button class="btn btn-accent mt-2">Se connecter</button>
    </form>
@endsection

@section('links')<a class="link" href="{{ route('login') }}">Vous êtes chargeur ? Espace chargeur</a>@endsection

@extends('admin.auth.layout', ['title' => 'Double authentification', 'text' => 'Saisissez le code à 6 chiffres affiché par votre application d’authentification.'])

@section('form')
    <div x-data="{ recovery: {{ $errors->has('recovery_code') ? 'true' : 'false' }} }" class="flex flex-col gap-4">
        <form method="post" action="{{ $action }}" class="flex flex-col gap-4" x-show="! recovery" data-once>
            @csrf
            <x-admin.form-field name="code" label="Code de vérification" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus />
            <button class="btn btn-accent mt-2">Vérifier</button>
        </form>
        <form method="post" action="{{ $action }}" class="flex flex-col gap-4" x-show="recovery" x-cloak data-once>
            @csrf
            <x-admin.form-field name="recovery_code" label="Code de secours" hint="Chaque code de secours ne sert qu’une fois." autocomplete="off" autocapitalize="off" spellcheck="false" required />
            <button class="btn btn-accent mt-2">Vérifier</button>
        </form>
        <button type="button" class="btn btn-ghost btn-sm" x-on:click="recovery = ! recovery" x-text="recovery ? 'Utiliser mon application d’authentification' : 'Utiliser un code de secours'">Utiliser un code de secours</button>
    </div>
@endsection

@section('links')<a class="link" href="{{ $loginUrl }}">Revenir à la connexion</a>@endsection

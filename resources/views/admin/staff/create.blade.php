@extends('layouts.admin', ['title' => 'Créer un agent', 'breadcrumbs' => [['label' => 'Agents OIC', 'url' => route('admin.staff.index')], ['label' => 'Créer un agent']]])

@section('content')
    @include('admin.staff.interrupted', ['text' => 'Le compte n’a pas été créé : votre mot de passe devait d’abord être confirmé. Vérifiez votre saisie, puis envoyez-la de nouveau.'])

    <x-admin.page-header eyebrow="Agents OIC" title="Créer un agent">
        <a class="btn btn-ghost" href="{{ route('admin.staff.index') }}">Retour aux agents</a>
    </x-admin.page-header>

    <form method="post" action="{{ route('admin.staff.store') }}" class="flex max-w-4xl flex-col gap-6" data-once>
        @csrf
        <x-admin.panel title="Identité">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.form-field name="name" label="Nom" maxlength="255" autocomplete="off" required />
                <x-admin.form-field name="phone" type="tel" label="Téléphone" maxlength="30" autocomplete="off" hint="Facultatif." />
                <div class="sm:col-span-2">
                    <x-admin.form-field name="email" type="email" label="E-mail" maxlength="255" autocomplete="off" required hint="Vérifiez bien l’adresse : le lien d’activation y est envoyé et elle ne pourra plus être modifiée." />
                </div>
            </div>
        </x-admin.panel>
        <x-admin.panel title="Droits">
            <x-admin.checkbox-group name="roles" label="Rôles" :options="$roles" required hint="Un rôle au moins. Sous chaque rôle : les modules qu’il ouvre." />
        </x-admin.panel>
        <div class="alert border-base-300 bg-base-100" role="note">
            <span>L’agent reçoit par e-mail un lien d’activation, valable {{ $activationTtl }} et utilisable une seule fois. Il choisit lui-même son mot de passe, puis active sa double authentification. Personne d’autre ne voit ce lien.</span>
        </div>
        <div class="flex flex-wrap gap-3">
            <button class="btn btn-accent">Créer le compte</button>
            <a class="btn btn-ghost" href="{{ route('admin.staff.index') }}">Annuler</a>
        </div>
    </form>
@endsection

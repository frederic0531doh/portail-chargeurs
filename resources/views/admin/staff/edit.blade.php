@extends('layouts.admin', ['title' => 'Modifier '.$agent->name, 'breadcrumbs' => [['label' => 'Agents OIC', 'url' => route('admin.staff.index')], ['label' => $agent->name, 'url' => route('admin.staff.show', $agent)], ['label' => 'Modifier']]])

@section('content')
    @include('admin.staff.interrupted', ['text' => 'Rien n’a été modifié : votre mot de passe devait d’abord être confirmé. Vérifiez votre saisie, puis envoyez-la de nouveau.'])

    <x-admin.page-header eyebrow="Agents OIC" :title="'Modifier '.$agent->name">
        <a class="btn btn-ghost" href="{{ route('admin.staff.show', $agent) }}">Retour à la fiche</a>
    </x-admin.page-header>

    <form method="post" action="{{ route('admin.staff.update', $agent) }}" class="flex max-w-4xl flex-col gap-6" data-once>
        @csrf
        @method('put')
        {{-- Celle de la page lue, gardée quand la saisie revient : ne jamais la remplacer par l'empreinte actuelle. --}}
        <input type="hidden" name="fingerprint" value="{{ old('fingerprint', $agent->staffFingerprint()) }}">
        <x-admin.panel title="Identité">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.form-field name="name" label="Nom" :value="$agent->name" maxlength="255" autocomplete="off" required />
                <x-admin.form-field name="phone" type="tel" label="Téléphone" :value="$agent->phone" maxlength="30" autocomplete="off" hint="Facultatif." />
            </div>
            <div class="min-w-0">
                <p class="font-medium">E-mail</p>
                <p class="break-words">{{ $agent->email }}</p>
                <p class="mt-1 text-sm text-base-content/70">L’adresse ne peut pas être modifiée. Si elle est fausse, désactivez ce compte et créez-en un autre avec la bonne adresse.</p>
            </div>
        </x-admin.panel>
        <x-admin.panel title="Droits">
            <x-admin.checkbox-group name="roles" label="Rôles" :options="$roles" :values="$agent->staffRoles->pluck('role')->map->value->all()" :locked="$locked" required
                hint="Un rôle au moins. Un changement s’applique aussitôt et l’agent en est prévenu par e-mail. Sous chaque rôle : les modules qu’il ouvre." />
        </x-admin.panel>
        <div class="flex flex-wrap gap-3">
            <button class="btn btn-accent">Enregistrer</button>
            <a class="btn btn-ghost" href="{{ route('admin.staff.show', $agent) }}">Annuler</a>
        </div>
    </form>
@endsection

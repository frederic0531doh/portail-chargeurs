@extends('layouts.admin', ['title' => 'Créer un client de télématique', 'breadcrumbs' => [['label' => 'Convois et géolocalisation', 'url' => route('admin.convoys.index')], ['label' => 'Clients de télématique', 'url' => route('admin.convoys.telemetry.index')], ['label' => 'Créer un client']]])

@section('content')
    <x-admin.page-header eyebrow="Clients de télématique" title="Créer un client de télématique">
        <a class="btn btn-ghost" href="{{ route('admin.convoys.telemetry.index') }}">Retour à la liste</a>
    </x-admin.page-header>

    <form method="post" action="{{ route('admin.convoys.telemetry.store') }}" class="flex max-w-2xl flex-col gap-6" data-once>
        @csrf
        <x-admin.panel title="Client">
            <x-admin.form-field name="name" label="Nom du client" maxlength="255" autocomplete="off" required hint="Le nom du prestataire, pour le reconnaître dans la liste." />
        </x-admin.panel>
        <div class="alert border-base-300 bg-base-100" role="note">
            <span>Le jeton s’affiche une seule fois, juste après la création : préparez-vous à le copier et à le transmettre au prestataire par un canal sûr. L’OIC n’en garde qu’une empreinte et ne pourra plus l’afficher.</span>
        </div>
        <div class="flex flex-wrap gap-3">
            <button class="btn btn-accent font-bold">Créer le client</button>
            <a class="btn btn-ghost" href="{{ route('admin.convoys.telemetry.index') }}">Annuler</a>
        </div>
    </form>
@endsection

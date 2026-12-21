@extends('layouts.admin', ['title' => 'Client de télématique créé', 'breadcrumbs' => [['label' => 'Convois et géolocalisation', 'url' => route('admin.convoys.index')], ['label' => 'Clients de télématique', 'url' => route('admin.convoys.telemetry.index')], ['label' => 'Client créé']]])

{{-- Réponse directe à la création, jamais mise en cache : le jeton n'est ni en session ni enregistré en clair. --}}
@section('content')
    <x-admin.page-header eyebrow="Clients de télématique" :title="'Client « '.$client->name.' » créé'" />

    <x-admin.panel title="Jeton du client" class="max-w-3xl">
        <div class="alert alert-warning" role="alert">
            <span class="font-medium">Copiez ce jeton maintenant : il ne sera plus jamais affiché. S’il est perdu, désactivez ce client et créez-en un autre.</span>
        </div>
        <div class="flex flex-col gap-1" x-data="{ copied: false }">
            <label for="jeton" class="font-medium">Jeton</label>
            <div class="join w-full">
                <input id="jeton" type="text" readonly value="{{ $token }}" autocomplete="off" spellcheck="false" class="input join-item w-full font-mono" x-on:focus="$event.target.select()">
                <button type="button" class="btn btn-primary join-item" x-on:click="navigator.clipboard.writeText(document.getElementById('jeton').value).then(() => copied = true)">Copier</button>
            </div>
            <p class="text-sm text-success" role="status" aria-live="polite" x-show="copied" x-cloak>Jeton copié.</p>
        </div>
        <p>Transmettez-le au prestataire par un canal sûr. Il l’envoie avec chaque lot de positions, dans l’en-tête <code class="font-mono">Authorization: Bearer &lt;jeton&gt;</code>, sur <code class="font-mono">POST /api/v1/telemetry/positions</code>.</p>
        <a class="btn btn-primary self-start" href="{{ route('admin.convoys.telemetry.index') }}">J’ai copié le jeton</a>
    </x-admin.panel>
@endsection

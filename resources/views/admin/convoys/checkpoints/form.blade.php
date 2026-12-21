@php
    $title = $checkpoint ? 'Modifier « '.$checkpoint->name.' »' : 'Ajouter un point de contrôle ou une zone';
@endphp
@extends('layouts.admin', ['title' => $title, 'breadcrumbs' => [['label' => 'Convois et géolocalisation', 'url' => route('admin.convoys.index')], ['label' => 'Points de contrôle et zones', 'url' => route('admin.convoys.checkpoints.index')], ['label' => $checkpoint ? 'Modifier' : 'Ajouter']]])

@section('content')
    <x-admin.page-header eyebrow="Points de contrôle et zones" :title="$title">
        <a class="btn btn-ghost" href="{{ route('admin.convoys.checkpoints.index') }}">Retour à la liste</a>
    </x-admin.page-header>

    @if ($activeConvoys > 0)
        <div class="alert alert-warning" role="note">
            <span class="font-medium">{{ $activeConvoys === 1 ? '1 convoi en cours a' : $activeConvoys.' convois en cours ont' }} cette zone pour destination : un changement de centre ou de rayon modifie le moment de leur arrivée automatique.</span>
        </div>
    @endif

    <form method="post" action="{{ $checkpoint ? route('admin.convoys.checkpoints.update', $checkpoint) : route('admin.convoys.checkpoints.store') }}" class="flex max-w-3xl flex-col gap-6" data-once>
        @csrf
        @if ($checkpoint) @method('put') @endif
        <x-admin.panel title="Point">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.form-field name="name" label="Nom" :value="$checkpoint?->name" maxlength="255" required />
                <x-admin.form-field name="kind" type="select" label="Type" :value="$checkpoint?->kind" :options="$kinds" placeholder="Choisir" required />
                <x-admin.form-field name="lat" label="Latitude" :value="$checkpoint?->lat" inputmode="decimal" required hint="En degrés décimaux, de −90 à 90, avec un point ou une virgule." />
                <x-admin.form-field name="lng" label="Longitude" :value="$checkpoint?->lng" inputmode="decimal" required hint="En degrés décimaux, de −180 à 180 ; négative à l’ouest de Greenwich." />
                <x-admin.form-field name="radius_m" type="number" label="Rayon (mètres)" :value="$checkpoint?->radius_m" min="10" max="100000" step="1" required hint="De 10 à 100 000 m." />
            </div>
        </x-admin.panel>
        <div class="flex flex-wrap gap-3">
            <button class="btn btn-accent font-bold">{{ $checkpoint ? 'Enregistrer' : 'Ajouter le point' }}</button>
            <a class="btn btn-ghost" href="{{ route('admin.convoys.checkpoints.index') }}">Annuler</a>
        </div>
    </form>
@endsection
